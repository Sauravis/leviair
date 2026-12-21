<?php

declare(strict_types=1);

namespace Leviair\Console;

use Leviair\Assets\Domain\Catalog;
use Leviair\Assets\Repository\CatalogRepository;
use Leviair\Assets\Service\AssetService;
use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Shared\Config\Settings;
use Leviair\Shared\Database\ConnectionFactory;
use Leviair\Shared\Database\DatabaseAccount;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Tickets\Domain\TicketActor;
use Leviair\Tickets\Repository\CategoryRepository;
use Leviair\Tickets\Service\TicketAssetService;
use Leviair\Tickets\Service\TicketService;
use Leviair\Users\Repository\DepartmentRepository;
use Leviair\Users\Repository\SupportGroupRepository;
use Leviair\Users\Repository\UserRepository;
use Leviair\Users\Service\UserService;
use LogicException;
use PDO;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * BORRA los datos de usuarios, organización, tickets e inventario y carga datos de demostración
 * deterministas. Lo usan el desarrollo local y las pruebas end-to-end.
 * Se niega a ejecutarse en producción.
 */
#[AsCommand(name: 'app:demo-reset', description: 'Reinicia la base de datos con datos de demostración (solo desarrollo)')]
final class DemoResetCommand extends Command
{
    public const string DEMO_PASSWORD = 'Leviair.Demo.2026';

    /** Tablas que se vacían, en orden compatible con las claves foráneas. */
    private const array TABLES = [
        'ticket_assets', 'asset_history', 'asset_assignments', 'assets', 'locations', 'asset_categories',
        'notifications', 'jobs', 'ticket_history', 'ticket_attachments', 'ticket_comments', 'tickets', 'ticket_categories',
        'support_group_user', 'password_resets', 'login_attempts', 'audit_logs', 'users', 'support_groups', 'departments',
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly ConnectionFactory $connections,
        private readonly Settings $settings,
        private readonly UserService $users,
        private readonly DepartmentRepository $departments,
        private readonly SupportGroupRepository $groups,
        private readonly CategoryRepository $categories,
        private readonly UserRepository $userRepository,
        private readonly TicketService $tickets,
        private readonly CatalogRepository $assetCatalogs,
        private readonly AssetService $assets,
        private readonly TicketAssetService $ticketAssets,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'No pedir confirmación');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($this->settings->environment->isProduction()) {
            $io->error('Este comando no se puede ejecutar en producción.');

            return Command::FAILURE;
        }

        if (!$this->connections->isConfigured(DatabaseAccount::Owner)) {
            $io->error('Hace falta la cuenta propietaria (DB_PASSWORD), que el contenedor no recibe. Usa `make demo`.');

            return Command::FAILURE;
        }

        if ($input->getOption('force') !== true && !$io->confirm(sprintf('Se BORRARÁN los usuarios de la base de datos «%s». ¿Continuar?', $this->settings->database->database), false)) {
            return Command::SUCCESS;
        }

        // Vaciar tablas (también audit_logs) es DDL: solo lo puede hacer la cuenta
        // propietaria, nunca la de la aplicación. Este comando no existe en producción.
        $owner = $this->connections->create(DatabaseAccount::Owner);
        $owner->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::TABLES as $table) {
            $owner->exec("TRUNCATE TABLE {$table}");
        }
        $owner->exec('SET FOREIGN_KEY_CHECKS = 1');

        $now = gmdate('Y-m-d H:i:s');
        $systems = $this->departments->insert('Sistemas', $now);
        $finance = $this->departments->insert('Administración y Finanzas', $now);
        $this->departments->insert('Recursos Humanos', $now);
        $n1 = $this->groups->insert('Soporte N1', 'Primer nivel: atención y resolución inicial', false, $now);
        $n2 = $this->groups->insert('Soporte N2', 'Segundo nivel: incidencias complejas', false, $now);
        $network = $this->groups->insert('Redes y Comunicaciones', 'Red, wifi y telefonía. Reparto automático entre sus miembros', true, $now);

        $categories = [
            'hardware' => $this->categories->insert('Hardware', 'Equipos, periféricos e impresoras', $n1, true, $now),
            'software' => $this->categories->insert('Software', 'Aplicaciones, instalaciones y licencias', $n1, true, $now),
            'network' => $this->categories->insert('Red y conectividad', 'Wifi, VPN, cableado e Internet', $network, true, $now),
            'access' => $this->categories->insert('Cuentas y accesos', 'Altas, permisos y contraseñas de otros sistemas', $n1, true, $now),
            'other' => $this->categories->insert('Otros', null, null, true, $now),
        ];

        $demoUsers = [
            ['Ana Administradora', 'admin@leviair.local', 'admin', $systems, []],
            ['Sergio Supervisor', 'supervisor@leviair.local', 'supervisor', $systems, [$n1, $n2, $network]],
            ['Teresa Técnica', 'tecnico@leviair.local', 'technician', $systems, [$n1, $network]],
            ['Ulises Usuario', 'usuario@leviair.local', 'user', $finance, []],
        ];

        $rows = [];
        $ids = [];
        foreach ($demoUsers as [$name, $email, $role, $departmentId, $groupIds]) {
            $ids[$role] = (int) $this->users->create(null, new Input([
                'name' => $name,
                'email' => $email,
                'password' => self::DEMO_PASSWORD,
                'role' => $role,
                'departmentId' => $departmentId,
                'groupIds' => $groupIds,
            ]), ClientContext::system())['id'];
            $rows[] = [$email, $role];
        }

        $assets = $this->loadAssets($ids, $now);
        $this->loadTickets($ids, $categories, $assets);
        $this->purgeUploads();

        $io->success('Datos de demostración cargados.');
        $io->table(['Correo', 'Rol'], $rows);
        $io->writeln(sprintf('Contraseña de todos los usuarios de demostración: <info>%s</info>', self::DEMO_PASSWORD));

        return Command::SUCCESS;
    }

    /**
     * Tickets de ejemplo en distintos estados, creados con los mismos casos de uso que
     * la API (dejan su historial). Ulises es el solicitante; Teresa (N1) los atiende.
     *
     * @param array<string, int> $users      código de rol => id
     * @param array<string, int> $categories clave => id
     * @param array<string, int> $assets     código de inventario => id
     */
    private function loadTickets(array $users, array $categories, array $assets): void
    {
        $client = ClientContext::system();
        $requester = $this->actor($users['user']);
        $technician = $this->actor($users['technician']);
        $open = fn(array $data): int => (int) $this->tickets->create($requester, new Input($data), $client)['id'];

        $printer = $open([
            'type' => 'incident',
            'title' => 'La impresora de la segunda planta no imprime',
            'description' => 'Los trabajos se quedan en cola y la impresora muestra el aviso «Error 50.4».',
            'categoryId' => $categories['hardware'],
        ]);
        // La técnica vincula la impresora al ticket desde la ficha.
        $this->ticketAssets->link($technician, $printer, new Input(['assetId' => $assets['IMP-0001']]), $client);

        $access = $open([
            'type' => 'request',
            'title' => 'Acceso a la carpeta compartida de Cierre contable',
            'description' => 'Necesito permisos de lectura y escritura para preparar el cierre del trimestre.',
            'categoryId' => $categories['access'],
        ]);
        $this->tickets->update($technician, $access, new Input(['assigneeId' => $users['technician'], 'impact' => 'high', 'urgency' => 'medium']), $client);
        $this->tickets->changeStatus($technician, $access, new Input(['status' => 'in_progress']), $client);
        $this->tickets->comment($technician, $access, new Input(['body' => 'Pendiente de la aprobación de tu responsable.', 'internal' => true]), ClientContext::system());
        $this->tickets->comment($technician, $access, new Input(['body' => 'Lo estoy tramitando. Te aviso en cuanto tengas acceso.']), ClientContext::system());

        $laptop = $open([
            'type' => 'incident',
            'title' => 'El portátil tarda mucho en arrancar',
            'description' => 'Desde la última actualización tarda más de cinco minutos en mostrar el escritorio.',
            'categoryId' => $categories['software'],
            // El usuario indica su portátil al abrir el ticket (es uno de sus equipos).
            'assetIds' => [$assets['POR-0001']],
        ]);
        $this->tickets->update($technician, $laptop, new Input(['assigneeId' => $users['technician']]), $client);
        $this->tickets->changeStatus($technician, $laptop, new Input(['status' => 'resolved', 'comment' => 'Desactivados los programas de inicio innecesarios. Ahora arranca en menos de un minuto.']), $client);

        // Redes reparte automáticamente: va al miembro con menos tickets abiertos (Sergio).
        $this->tickets->create($technician, new Input([
            'type' => 'incident',
            'title' => 'Cortes de wifi en la sala de reuniones',
            'description' => 'La conexión se cae cada pocos minutos durante las videollamadas.',
            'categoryId' => $categories['network'],
        ]), $client);

        // Antigüedad para ver el SLA en marcha: la impresora (P3, 4 h para responder) lleva
        // 3 h 30 min sin respuesta (en riesgo) y el acceso (P2, 8 h para resolver) lleva 9 h
        // abierto (incumplido). El worker enviará los avisos correspondientes.
        $this->backdate($printer, 210);
        $this->backdate($access, 540);
    }

    /**
     * Inventario de ejemplo con equipos en todos los estados, creados con los casos de
     * uso de la API (dejan su historial y sus asignaciones). Ana da de alta y Sergio entrega.
     *
     * @param array<string, int> $users código de rol => id
     *
     * @return array<string, int> código de inventario => id
     */
    private function loadAssets(array $users, string $now): array
    {
        $client = ClientContext::system();
        $admin = $this->user($users['admin']);
        $supervisor = $this->user($users['supervisor']);
        $date = static fn(string $modifier): string => gmdate('Y-m-d', (int) strtotime($modifier));

        $category = [
            'workplace' => $this->assetCatalogs->insert(Catalog::Categories, 'Puesto de trabajo', 'Ordenadores, monitores y periféricos de los empleados', true, $now),
            'mobility' => $this->assetCatalogs->insert(Catalog::Categories, 'Movilidad', 'Portátiles, móviles y tabletas', true, $now),
            'printing' => $this->assetCatalogs->insert(Catalog::Categories, 'Impresión', 'Impresoras y escáneres', true, $now),
            'infrastructure' => $this->assetCatalogs->insert(Catalog::Categories, 'Infraestructura', 'Servidores y equipos de red', true, $now),
        ];
        $location = [
            'floor2' => $this->assetCatalogs->insert(Catalog::Locations, 'Oficina central · Planta 2', 'Administración y Finanzas', true, $now),
            'floor1' => $this->assetCatalogs->insert(Catalog::Locations, 'Oficina central · Planta 1', 'Sistemas y Recursos Humanos', true, $now),
            'meeting' => $this->assetCatalogs->insert(Catalog::Locations, 'Sala de reuniones Atlántico', 'Planta 1, junto a recepción', true, $now),
            'store' => $this->assetCatalogs->insert(Catalog::Locations, 'Almacén de Sistemas', 'Sótano, acceso con tarjeta', true, $now),
        ];

        $assets = [
            ['POR-0001', 'PF4XK2L9', 'laptop', 'mobility', 'Lenovo', 'ThinkPad T14 Gen 4', 'floor2', '-9 months', 1249.00, '+27 months'],
            ['MON-0001', 'CN0H9F2D', 'monitor', 'workplace', 'Dell', 'P2423D', 'floor2', '-9 months', 289.90, '+27 months'],
            ['POR-0002', '5CG3471QZB', 'laptop', 'mobility', 'HP', 'EliteBook 840 G10', 'floor1', '-14 months', 1390.00, '+22 months'],
            ['IMP-0001', 'PHBQK21877', 'printer', 'printing', 'HP', 'LaserJet Enterprise M507dn', 'floor2', '-35 months', 642.00, '+1 month'],
            ['MOV-0001', 'R5CX10ABCDE', 'phone', 'mobility', 'Samsung', 'Galaxy A55', 'store', '-2 months', 399.00, '+22 months'],
            ['PER-0001', null, 'peripheral', 'workplace', 'Logitech', 'MX Keys', 'store', '-2 months', 109.99, '+10 months'],
            ['RED-0001', 'FGL2231X0AB', 'other', 'infrastructure', 'Cisco', 'Catalyst 9200L 24P', 'meeting', '-20 months', 1830.00, '+16 months'],
            ['POR-0003', 'PF1ABCD2', 'laptop', 'mobility', 'Lenovo', 'ThinkPad T480', 'store', '-6 years', 1100.00, '-3 years'],
        ];

        /** @var array<string, int> $ids */
        $ids = [];
        foreach ($assets as [$code, $serial, $type, $categoryKey, $manufacturer, $model, $locationKey, $purchased, $cost, $warranty]) {
            $ids[$code] = (int) $this->assets->create($admin, new Input([
                'code' => $code,
                'serialNumber' => $serial,
                'type' => $type,
                'categoryId' => $category[$categoryKey],
                'manufacturer' => $manufacturer,
                'model' => $model,
                'locationId' => $location[$locationKey],
                'purchaseDate' => $date($purchased),
                'supplier' => 'Distribuciones Informáticas del Norte',
                'cost' => $cost,
                'warrantyEnd' => $date($warranty),
            ]), $client)['id'];
        }

        $assign = fn(string $code, int $userId, ?string $notes = null): array => $this->assets->assign($supervisor, $ids[$code], new Input(['userId' => $userId, 'notes' => $notes]), $client);
        $assign('POR-0001', $users['user'], 'Entregado con cargador y funda.');
        $assign('MON-0001', $users['user']);
        // Cambio de responsable: el portátil pasa de Sergio a Teresa.
        $assign('POR-0002', $users['supervisor'], 'Equipo provisional.');
        $assign('POR-0002', $users['technician'], 'Equipo de trabajo de la técnica de N1.');
        $this->assets->changeStatus($supervisor, $ids['IMP-0001'], new Input(['status' => 'in_repair']), $client);
        $this->assets->update($admin, $ids['IMP-0001'], new Input(['notes' => 'Error 50.4 del fusor. Pendiente de pieza del servicio técnico.']), $client);
        $this->assets->changeStatus($admin, $ids['POR-0003'], new Input(['status' => 'retired']), $client);

        return $ids;
    }

    private function user(int $userId): AuthenticatedUser
    {
        return $this->userRepository->findAuthenticated($userId) ?? throw new LogicException('Usuario de demostración no encontrado.');
    }

    /**
     * Retrasa todas las fechas de un ticket y de su actividad, como si se hubiera abierto antes.
     */
    private function backdate(int $ticketId, int $minutes): void
    {
        $columns = ['created_at', 'updated_at', 'first_response_at', 'response_due_at', 'resolution_due_at', 'sla_paused_at', 'resolved_at'];
        $set = implode(', ', array_map(static fn(string $column): string => "{$column} = {$column} - INTERVAL ? MINUTE", $columns));
        $this->pdo->prepare("UPDATE tickets SET {$set} WHERE id = ?")->execute([...array_fill(0, count($columns), $minutes), $ticketId]);

        foreach (['ticket_history', 'ticket_comments'] as $table) {
            $this->pdo->prepare("UPDATE {$table} SET created_at = created_at - INTERVAL ? MINUTE WHERE ticket_id = ?")->execute([$minutes, $ticketId]);
        }
    }

    private function actor(int $userId): TicketActor
    {
        return $this->tickets->actor($this->user($userId));
    }

    /**
     * Borra los adjuntos que quedaran en disco: sus registros se acaban de vaciar.
     */
    private function purgeUploads(): void
    {
        foreach (glob($this->settings->uploadsPath . '/*') ?: [] as $file) {
            if (preg_match('/^[a-f0-9]{64}$/', basename($file)) === 1) {
                unlink($file);
            }
        }
    }
}
