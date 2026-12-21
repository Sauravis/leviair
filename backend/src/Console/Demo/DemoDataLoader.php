<?php

declare(strict_types=1);

namespace Leviair\Console\Demo;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Leviair\Assets\Domain\Catalog;
use Leviair\Assets\Repository\CatalogRepository;
use Leviair\Assets\Service\AssetService;
use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Console\DemoResetCommand;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Sla\Service\SlaMonitor;
use Leviair\Tickets\Domain\TicketActor;
use Leviair\Tickets\Repository\CategoryRepository;
use Leviair\Tickets\Service\AutoCloseResolvedTickets;
use Leviair\Tickets\Service\TicketAssetService;
use Leviair\Tickets\Service\TicketService;
use Leviair\Users\Repository\DepartmentRepository;
use Leviair\Users\Repository\SupportGroupRepository;
use Leviair\Users\Repository\UserRepository;
use Leviair\Users\Service\UserService;
use LogicException;
use PDO;

/**
 * Datos de demostración con unas seis semanas de actividad: la organización, el
 * inventario y unos cuarenta tickets que se abren, se atienden, se escalan, esperan
 * al solicitante, se resuelven, se reabren y se cierran a lo largo de los días.
 *
 * Todo pasa por los mismos casos de uso que la API, con un reloj simulado que avanza
 * de un suceso al siguiente: historial, comentarios, SLA, notificaciones y auditoría
 * llevan así fechas coherentes entre sí. Cada media hora simulada se ejecutan las
 * tareas del worker (vigilancia del SLA y cierre automático), como en producción.
 *
 * Las fechas se expresan en días laborables hacia atrás desde hoy («wd:3 09:30», en
 * hora de Madrid), en minutos antes de ahora («ago:90») o como intervalo desde el paso
 * anterior del mismo ticket («+20 min», «+2 h»). Ninguna puede quedar en el futuro.
 *
 * Se carga en una sola transacción: el worker real no ve datos a medias.
 */
final class DemoDataLoader
{
    private const string TIMEZONE = 'Europe/Madrid';
    private const string FORMAT = 'Y-m-d H:i:s';
    private const int TICK_MINUTES = 30;

    /** clave => [nombre, correo, rol, departamento, grupos, alta] */
    private const array PEOPLE = [
        'ana' => ['Ana Administradora', 'admin@leviair.local', 'admin', 'systems', [], 'wd:32 08:00'],
        'sergio' => ['Sergio Supervisor', 'supervisor@leviair.local', 'supervisor', 'systems', ['n1', 'n2', 'network'], 'wd:32 08:05'],
        'teresa' => ['Teresa Técnica', 'tecnico@leviair.local', 'technician', 'systems', ['n1', 'network'], 'wd:32 08:10'],
        'nicolas' => ['Nicolás Navarro', 'nicolas.navarro@leviair.local', 'technician', 'systems', ['n2'], 'wd:32 08:15'],
        'ulises' => ['Ulises Usuario', 'usuario@leviair.local', 'user', 'finance', [], 'wd:32 08:20'],
        'marta' => ['Marta Iglesias', 'marta.iglesias@leviair.local', 'user', 'finance', [], 'wd:32 08:25'],
        'javier' => ['Javier Ortega', 'javier.ortega@leviair.local', 'user', 'sales', [], 'wd:32 08:30'],
        'carmen' => ['Carmen Vidal', 'carmen.vidal@leviair.local', 'user', 'sales', [], 'wd:32 08:35'],
        'elena' => ['Elena Ruiz', 'elena.ruiz@leviair.local', 'user', 'hr', [], 'wd:32 08:40'],
        'isabel' => ['Isabel Prieto', 'isabel.prieto@leviair.local', 'user', 'hr', [], 'wd:32 08:45'],
        'pablo' => ['Pablo Herrera', 'pablo.herrera@leviair.local', 'user', 'operations', [], 'wd:32 08:50'],
        'raul' => ['Raúl Domínguez', 'raul.dominguez@leviair.local', 'user', 'operations', [], 'wd:32 08:55'],
        // Se incorpora a mitad del periodo.
        'lucia' => ['Lucía Martín', 'lucia.martin@leviair.local', 'technician', 'systems', ['n1'], 'wd:16 11:30'],
    ];

    /** código => [serie, tipo, categoría, fabricante, modelo, ubicación, compra, coste, fin de garantía] */
    private const array ASSETS = [
        'POR-0001' => ['PF4XK2L9', 'laptop', 'mobility', 'Lenovo', 'ThinkPad T14 Gen 4', 'floor2', '-9 months', 1249.00, '+27 months'],
        'MON-0001' => ['CN0H9F2D', 'monitor', 'workplace', 'Dell', 'P2423D', 'floor2', '-9 months', 289.90, '+27 months'],
        'POR-0002' => ['5CG3471QZB', 'laptop', 'mobility', 'HP', 'EliteBook 840 G10', 'floor1', '-14 months', 1390.00, '+22 months'],
        'IMP-0001' => ['PHBQK21877', 'printer', 'printing', 'HP', 'LaserJet Enterprise M507dn', 'floor2', '-35 months', 642.00, '+1 month'],
        'MOV-0001' => ['R5CX10ABCDE', 'phone', 'mobility', 'Samsung', 'Galaxy A55', 'store', '-2 months', 399.00, '+22 months'],
        'PER-0001' => [null, 'peripheral', 'workplace', 'Logitech', 'MX Keys', 'store', '-2 months', 109.99, '+10 months'],
        'RED-0001' => ['FGL2231X0AB', 'other', 'infrastructure', 'Cisco', 'Catalyst 9200L 24P', 'meeting', '-20 months', 1830.00, '+16 months'],
        'POR-0003' => ['PF1ABCD2', 'laptop', 'mobility', 'Lenovo', 'ThinkPad T480', 'store', '-6 years', 1100.00, '-3 years'],
        'POR-0004' => ['HXT7Q34', 'laptop', 'mobility', 'Dell', 'Latitude 7440', 'floor2', '-11 months', 1185.00, '+25 months'],
        'MON-0002' => ['CN0H9F7K', 'monitor', 'workplace', 'Dell', 'P2423D', 'floor2', '-11 months', 289.90, '+25 months'],
        'POR-0005' => ['PF4XK3M1', 'laptop', 'mobility', 'Lenovo', 'ThinkPad T14 Gen 4', 'floor3', '-9 months', 1249.00, '+27 months'],
        'MOV-0002' => ['R5CX10FGHIJ', 'phone', 'mobility', 'Samsung', 'Galaxy A55', 'floor3', '-5 months', 399.00, '+19 months'],
        'POR-0006' => ['5CG3471RTX', 'laptop', 'mobility', 'HP', 'EliteBook 840 G10', 'floor1', '-14 months', 1390.00, '+22 months'],
        'POR-0007' => ['HXT7Q51', 'laptop', 'mobility', 'Dell', 'Latitude 7440', 'floor3', '-11 months', 1185.00, '+25 months'],
        'PER-0002' => [null, 'peripheral', 'workplace', 'Jabra', 'Evolve2 65', 'floor3', '-7 months', 219.00, '+17 months'],
        'POR-0008' => ['PW0BX7Y2', 'laptop', 'mobility', 'Lenovo', 'ThinkPad E14 Gen 5', 'floor1', '-18 months', 879.00, '+6 months'],
        'ORD-0001' => ['8CC2290KQX', 'desktop', 'workplace', 'HP', 'Elite Mini 800 G9', 'dock', '-16 months', 845.00, '+20 months'],
        'MON-0003' => ['CN0K3R8T', 'monitor', 'workplace', 'Dell', 'P2723DE', 'dock', '-16 months', 389.00, '+20 months'],
        'ORD-0002' => ['8CC2290KRZ', 'desktop', 'workplace', 'HP', 'Elite Mini 800 G9', 'dock', '-16 months', 845.00, '+20 months'],
        'POR-0009' => ['PF3MN8QW', 'laptop', 'mobility', 'Lenovo', 'ThinkPad P14s Gen 4', 'floor1', '-10 months', 1640.00, '+26 months'],
        'IMP-0002' => ['E78123K9N', 'printer', 'printing', 'Brother', 'MFC-L8900CDW', 'floor3', '-26 months', 729.00, '+10 months'],
        'MON-0004' => ['H4ZW901234', 'monitor', 'workplace', 'Samsung', 'S24C450', 'store', '-4 months', 159.00, '+20 months'],
        'PER-0003' => [null, 'peripheral', 'workplace', 'Logitech', 'MK295', 'store', '-3 months', 39.90, '+21 months'],
        // Se dan de alta más tarde, cuando llegan.
        'POR-0010' => ['PF5AB12C', 'laptop', 'mobility', 'Lenovo', 'ThinkPad T14 Gen 5', 'store', '-5 weeks', 1315.00, '+35 months'],
        'MOV-0003' => ['F2LXK9P0Q1', 'phone', 'mobility', 'Apple', 'iPhone 15', 'store', '-3 weeks', 869.00, '+11 months'],
    ];

    /** Altas de inventario posteriores a la carga inicial. */
    private const array LATE_ASSETS = ['POR-0010' => 'wd:16 12:00', 'MOV-0003' => 'wd:7 16:00'];

    private DateTimeImmutable $end;
    private ClientContext $client;
    private DateTimeImmutable $nextTick;

    /** @var list<array{at: DateTimeImmutable, run: Closure}> */
    private array $events = [];

    /** @var array<string, int> */
    private array $people = [];

    /** @var array<string, int> */
    private array $departments = [];

    /** @var array<string, int> */
    private array $groups = [];

    /** @var array<string, int> */
    private array $categories = [];

    /** @var array<string, int> */
    private array $assetCategories = [];

    /** @var array<string, int> */
    private array $locations = [];

    /** @var array<string, int> */
    private array $assetIds = [];

    /** @var array<int, int> índice de definición => id del ticket */
    private array $ticketIds = [];

    public function __construct(
        private readonly PDO $pdo,
        private readonly TransactionRunner $transactions,
        private readonly DemoClock $clock,
        private readonly UserService $users,
        private readonly UserRepository $userRepository,
        private readonly DepartmentRepository $departmentRepository,
        private readonly SupportGroupRepository $groupRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly CatalogRepository $assetCatalogs,
        private readonly AssetService $assets,
        private readonly TicketService $tickets,
        private readonly TicketAssetService $ticketAssets,
        private readonly SlaMonitor $slaMonitor,
        private readonly AutoCloseResolvedTickets $autoClose,
    ) {}

    /**
     * Carga los datos (las tablas deben estar vacías). El reloj marca el final del periodo.
     *
     * @return list<array{0: string, 1: string}> correo y rol de cada cuenta
     */
    public function load(): array
    {
        $this->end = $this->clock->now();
        $this->client = ClientContext::system();

        return $this->transactions->run(function (): array {
            $start = $this->time('wd:32 08:00');
            $this->clock->set($start);
            $this->nextTick = $start;

            $this->organization($start);
            $this->inventory($start);
            $this->history();
            $this->play();
            $this->settle();

            return array_values(array_map(static fn(array $person): array => [$person[1], $person[2]], self::PEOPLE));
        });
    }

    // ---------------------------------------------------------------- organización

    private function organization(DateTimeImmutable $start): void
    {
        $this->at($start, function (): void {
            $now = $this->stamp();
            foreach ([
                'systems' => 'Sistemas',
                'finance' => 'Administración y Finanzas',
                'hr' => 'Recursos Humanos',
                'sales' => 'Comercial',
                'operations' => 'Operaciones',
            ] as $key => $name) {
                $this->departments[$key] = $this->departmentRepository->insert($name, $now);
            }

            $this->groups['n1'] = $this->groupRepository->insert('Soporte N1', 'Primer nivel: atención y resolución inicial', false, $now);
            $this->groups['n2'] = $this->groupRepository->insert('Soporte N2', 'Segundo nivel: incidencias complejas', false, $now);
            $this->groups['network'] = $this->groupRepository->insert('Redes y Comunicaciones', 'Red, wifi y telefonía. Reparto automático entre sus miembros', true, $now);

            $this->categories = [
                'hardware' => $this->categoryRepository->insert('Hardware', 'Equipos, periféricos e impresoras', $this->groups['n1'], true, $now),
                'software' => $this->categoryRepository->insert('Software', 'Aplicaciones, instalaciones y licencias', $this->groups['n1'], true, $now),
                'network' => $this->categoryRepository->insert('Red y conectividad', 'Wifi, VPN, cableado e Internet', $this->groups['network'], true, $now),
                'access' => $this->categoryRepository->insert('Cuentas y accesos', 'Altas, permisos y contraseñas de otros sistemas', $this->groups['n1'], true, $now),
                'other' => $this->categoryRepository->insert('Otros', null, null, true, $now),
            ];
        });

        foreach (self::PEOPLE as $key => [$name, $email, $role, $department, $groups, $joined]) {
            $this->at($this->time($joined), function () use ($key, $name, $email, $role, $department, $groups): void {
                // La administradora se crea a sí misma desde la consola; al resto los da de alta ella.
                $this->people[$key] = (int) $this->users->create($this->people === [] ? null : $this->user('ana'), new Input([
                    'name' => $name,
                    'email' => $email,
                    'password' => DemoResetCommand::DEMO_PASSWORD,
                    'role' => $role,
                    'departmentId' => $this->departments[$department],
                    'groupIds' => array_map(fn(string $group): int => $this->groups[$group], $groups),
                ]), $this->client)['id'];
            });
        }

        // Isabel termina su contrato: la administración desactiva su cuenta.
        $this->at($this->time('wd:8 17:15'), fn(): array => $this->users->update($this->user('ana'), $this->people['isabel'], new Input(['isActive' => false]), $this->client));
    }

    // ---------------------------------------------------------------- inventario

    private function inventory(DateTimeImmutable $start): void
    {
        $this->at($start->modify('+1 hour'), function (): void {
            $now = $this->stamp();
            $this->assetCategories = [
                'workplace' => $this->assetCatalogs->insert(Catalog::Categories, 'Puesto de trabajo', 'Ordenadores, monitores y periféricos de los empleados', true, $now),
                'mobility' => $this->assetCatalogs->insert(Catalog::Categories, 'Movilidad', 'Portátiles, móviles y tabletas', true, $now),
                'printing' => $this->assetCatalogs->insert(Catalog::Categories, 'Impresión', 'Impresoras y escáneres', true, $now),
                'infrastructure' => $this->assetCatalogs->insert(Catalog::Categories, 'Infraestructura', 'Servidores y equipos de red', true, $now),
            ];
            $this->locations = [
                'floor2' => $this->assetCatalogs->insert(Catalog::Locations, 'Oficina central · Planta 2', 'Administración y Finanzas', true, $now),
                'floor1' => $this->assetCatalogs->insert(Catalog::Locations, 'Oficina central · Planta 1', 'Sistemas y Recursos Humanos', true, $now),
                'floor3' => $this->assetCatalogs->insert(Catalog::Locations, 'Oficina central · Planta 3', 'Comercial', true, $now),
                'meeting' => $this->assetCatalogs->insert(Catalog::Locations, 'Sala de reuniones Atlántico', 'Planta 1, junto a recepción', true, $now),
                'dock' => $this->assetCatalogs->insert(Catalog::Locations, 'Almacén logístico · Muelle de carga', 'Operaciones', true, $now),
                'store' => $this->assetCatalogs->insert(Catalog::Locations, 'Almacén de Sistemas', 'Sótano, acceso con tarjeta', true, $now),
            ];
        });

        // Ana da de alta el inventario existente la primera mañana; lo que llega después, el día que llega.
        $minute = 70;
        foreach (array_keys(self::ASSETS) as $code) {
            $at = isset(self::LATE_ASSETS[$code]) ? $this->time(self::LATE_ASSETS[$code]) : $start->modify(sprintf('+%d minutes', $minute += 3));
            $this->at($at, fn() => $this->registerAsset($code));
        }

        // Entregas de Sergio. El portátil POR-0002 pasa de Sergio a Teresa.
        foreach ([
            ['wd:31 09:30', 'POR-0001', 'ulises', 'Entregado con cargador y funda.'],
            ['wd:31 09:35', 'MON-0001', 'ulises', null],
            ['wd:31 09:50', 'POR-0004', 'marta', 'Entregado con cargador y funda.'],
            ['wd:31 09:55', 'MON-0002', 'marta', null],
            ['wd:31 10:10', 'POR-0002', 'sergio', 'Equipo provisional.'],
            ['wd:31 10:30', 'POR-0005', 'javier', 'Entregado con cargador y mochila.'],
            ['wd:31 10:35', 'MOV-0002', 'javier', 'Línea de empresa con datos ilimitados.'],
            ['wd:31 11:00', 'POR-0006', 'elena', null],
            ['wd:31 11:20', 'POR-0007', 'carmen', 'Entregado con cargador y mochila.'],
            ['wd:31 11:25', 'PER-0002', 'carmen', 'Auriculares para las llamadas con clientes.'],
            ['wd:31 12:00', 'POR-0008', 'isabel', null],
            ['wd:31 12:30', 'ORD-0001', 'pablo', 'Puesto fijo del muelle de carga.'],
            ['wd:31 12:35', 'MON-0003', 'pablo', null],
            ['wd:31 13:00', 'ORD-0002', 'raul', 'Puesto fijo del muelle de carga.'],
            ['wd:31 13:30', 'POR-0009', 'nicolas', null],
            ['wd:29 10:00', 'POR-0002', 'teresa', 'Equipo de trabajo de la técnica de N1.'],
            ['wd:20 09:00', 'MON-0004', 'elena', 'Segundo monitor para el puesto de nóminas.'],
            ['wd:15 08:45', 'POR-0010', 'lucia', 'Equipo de bienvenida.'],
            ['wd:7 11:20', 'PER-0003', 'raul', 'Para el nuevo puesto del muelle.'],
            ['wd:6 09:00', 'MOV-0003', 'carmen', 'Para las visitas a clientes.'],
        ] as [$at, $code, $person, $notes]) {
            $this->at($this->time($at), fn(): array => $this->assets->assign($this->user('sergio'), $this->assetIds[$code], new Input([
                'userId' => $this->people[$person],
                'notes' => $notes,
            ]), $this->client));
        }

        $this->at($this->time('wd:30 16:00'), fn(): array => $this->assets->changeStatus($this->user('ana'), $this->assetIds['POR-0003'], new Input(['status' => 'retired']), $this->client));
        $this->at($this->time('wd:8 17:00'), fn(): array => $this->assets->returnAsset($this->user('sergio'), $this->assetIds['POR-0008'], new Input([
            'notes' => 'Devuelto por fin de contrato. Pendiente de formatear.',
            'locationId' => $this->locations['store'],
        ]), $this->client));
        // La impresora de la planta 2 vuelve a fallar hoy: se envía al servicio técnico.
        $this->at($this->time('ago:180'), fn(): array => $this->assets->changeStatus($this->user('sergio'), $this->assetIds['IMP-0001'], new Input(['status' => 'in_repair']), $this->client));
        $this->at($this->time('ago:178'), fn(): array => $this->assets->update($this->user('ana'), $this->assetIds['IMP-0001'], new Input([
            'notes' => 'Error 50.4 del fusor. Pendiente de pieza del servicio técnico.',
        ]), $this->client));
    }

    private function registerAsset(string $code): void
    {
        [$serial, $type, $category, $manufacturer, $model, $location, $purchased, $cost, $warranty] = self::ASSETS[$code];
        $this->assetIds[$code] = (int) $this->assets->create($this->user('ana'), new Input([
            'code' => $code,
            'serialNumber' => $serial,
            'type' => $type,
            'categoryId' => $this->assetCategories[$category],
            'manufacturer' => $manufacturer,
            'model' => $model,
            'locationId' => $this->locations[$location],
            'purchaseDate' => $this->end->modify($purchased)->format('Y-m-d'),
            'supplier' => 'Distribuciones Informáticas del Norte',
            'cost' => $cost,
            'warrantyEnd' => $this->end->modify($warranty)->format('Y-m-d'),
        ]), $this->client)['id'];
    }

    // ---------------------------------------------------------------- tickets

    /**
     * Seis semanas de tickets. Los de los últimos días dejan la foto actual: colas sin
     * asignar, trabajo en curso, tickets que esperan respuesta, uno en riesgo y otro
     * con el SLA incumplido. Ulises (usuario) solo es solicitante de los suyos.
     */
    private function history(): void
    {
        $this->ticket('wd:30 09:10', 'marta', 'hardware', 'incident', 'El monitor parpadea al conectar el portátil a la base', 'Desde esta mañana el monitor se apaga y se enciende cada pocos segundos cuando conecto el portátil a la base USB-C.', [
            ['+25 min', 'teresa', 'take'],
            ['+5 min', 'teresa', 'start'],
            ['+10 min', 'teresa', 'link', 'MON-0002'],
            ['+1 h', 'teresa', 'resolve', 'Actualizado el firmware de la base y sustituido el cable USB-C. El monitor ya no parpadea.'],
            ['wd:29 08:50', 'marta', 'close'],
        ]);
        $this->ticket('wd:29 10:30', 'javier', 'software', 'request', 'Instalar el complemento de firma electrónica en Chrome', 'Lo necesito para firmar los contratos de los clientes desde el navegador.', [
            ['+35 min', 'teresa', 'take'],
            ['+5 min', 'teresa', 'start'],
            ['+1 h', 'teresa', 'resolve', 'Instalado el complemento y comprobado con un documento de prueba.'],
        ]);
        $this->ticket('wd:29 13:00', 'raul', 'access', 'request', 'Restablecer la contraseña del portal de proveedores', 'He olvidado la contraseña del portal de pedidos a proveedores y no me llega el correo de recuperación.', [
            ['+15 min', 'teresa', 'take'],
            ['+10 min', 'teresa', 'resolve', 'Contraseña restablecida y enviada por un canal seguro. Cámbiala al entrar.'],
        ]);
        $this->ticket('wd:28 08:15', 'pablo', 'network', 'incident', 'La VPN se desconecta cada media hora', 'Teletrabajo desde casa y la VPN se corta cada media hora; tengo que volver a iniciar sesión.', [
            ['+45 min', 'assignee', 'reply', '¿Qué versión del cliente VPN tienes instalada? Aparece en Ayuda > Acerca de.'],
            ['+30 min', 'pablo', 'reply', 'La 7.0.2.'],
            ['+10 min', 'assignee', 'start'],
            ['+2 h', 'assignee', 'resolve', 'Actualizado el cliente VPN a la última versión y ajustado el tiempo de inactividad del perfil.'],
            ['wd:27 09:00', 'pablo', 'close'],
        ]);
        $this->ticket('wd:27 11:45', 'elena', 'access', 'request', 'Alta de usuario para la nueva incorporación de Recursos Humanos', 'El lunes se incorpora una técnica de selección. Necesita cuenta, correo y acceso a las carpetas del departamento.', [
            ['+15 min', 'teresa', 'take', ['urgency' => 'high']],
            ['+10 min', 'teresa', 'start'],
            ['+5 min', 'teresa', 'pending', '¿Me confirmas su nombre completo y a qué carpetas necesita acceso?'],
            ['wd:26 09:10', 'elena', 'reply', 'Se llama Laura Gil. Necesita Selección y Formación, y solo lectura en Nóminas.'],
            ['+1 h', 'teresa', 'note', 'Cuenta creada. Las credenciales se entregan en mano.'],
            ['+50 min', 'teresa', 'resolve', 'Cuenta y correo creados, con acceso a Selección y Formación y lectura en Nóminas. Las credenciales se entregan en mano el primer día.'],
        ]);
        $this->ticket('wd:26 15:20', 'carmen', 'hardware', 'incident', 'El portátil no carga la batería', 'Con el cargador conectado se queda en el 0 % y el piloto no se enciende.', [
            ['+10 min', 'teresa', 'take'],
            ['+10 min', 'teresa', 'pending', 'Pásate por Sistemas (planta 1) con el portátil y el cargador y lo revisamos.'],
            ['wd:25 09:30', 'carmen', 'reply', 'Te lo bajo ahora.'],
            ['+30 min', 'teresa', 'resolve', 'El cargador estaba dañado. Te hemos dado uno nuevo y la batería carga con normalidad.'],
            ['+20 min', 'carmen', 'close'],
        ], ['POR-0007']);
        $this->ticket('wd:25 09:00', 'raul', 'software', 'incident', 'Error al abrir el ERP: «licencia no válida»', 'Al entrar en el ERP aparece «licencia no válida» y no deja trabajar. A mis compañeros del almacén les pasa lo mismo.', [
            ['+8 min', 'sergio', 'assign', ['to' => 'teresa', 'impact' => 'high', 'urgency' => 'high']],
            ['+4 min', 'teresa', 'start'],
            ['+15 min', 'teresa', 'note', 'No es del puesto: falla en todo el almacén. Parece del servidor de licencias.'],
            ['+5 min', 'sergio', 'assign', ['group' => 'n2']],
            ['+7 min', 'nicolas', 'take'],
            ['+20 min', 'nicolas', 'note', 'El servidor de licencias se reinició de madrugada y el servicio no arrancó.'],
            ['+15 min', 'nicolas', 'resolve', 'Reiniciado el servicio de licencias del ERP. Ya podéis acceder con normalidad.'],
            ['+25 min', 'raul', 'close'],
        ]);
        $this->ticket('wd:24 10:20', 'ulises', 'software', 'request', 'Instalar Power BI Desktop', 'Necesito Power BI Desktop para preparar los informes mensuales de Finanzas.', [
            ['+20 min', 'teresa', 'take', ['impact' => 'low', 'urgency' => 'low']],
            ['+1 h', 'teresa', 'start'],
            ['+30 min', 'teresa', 'resolve', 'Instalado Power BI Desktop. La licencia Pro la solicita tu responsable.'],
        ]);
        $this->ticket('wd:24 12:40', 'isabel', 'access', 'incident', 'No puedo entrar en la intranet', 'Desde que cambié la contraseña la intranet dice que mi usuario no tiene permisos.', [
            ['+10 min', 'teresa', 'take'],
            ['+5 min', 'teresa', 'resolve', 'El navegador guardaba la sesión antigua. Borrada la caché y comprobado el acceso.'],
            ['+30 min', 'isabel', 'close'],
        ]);
        $this->ticket('wd:23 08:40', 'marta', 'network', 'incident', 'La wifi de la planta 2 va muy lenta', 'Desde ayer las páginas tardan mucho en cargar y las videollamadas se cortan.', [
            ['+20 min', 'assignee', 'start'],
            ['+5 min', 'assignee', 'reply', 'Estamos revisando el punto de acceso de la planta 2.'],
            ['+2 h', 'assignee', 'resolve', 'Reiniciado el punto de acceso y cambiado de canal por interferencias.'],
            ['wd:22 09:15', 'marta', 'reopen', 'Vuelve a ir muy lento a primera hora.'],
            ['+15 min', 'assignee', 'start'],
            ['+3 h', 'assignee', 'resolve', 'Sustituido el punto de acceso de la planta 2 por uno nuevo. La velocidad ya es normal.'],
            ['+30 min', 'marta', 'close'],
        ]);
        $this->ticket('wd:22 16:30', 'javier', 'hardware', 'incident', 'El móvil de empresa no sincroniza el correo', 'Desde esta tarde no recibo correos en el móvil, aunque en el portátil sí.', [
            ['+10 min', 'teresa', 'take'],
            ['+5 min', 'teresa', 'pending', '¿Te aparece algún aviso en la cuenta de correo del móvil?'],
            ['wd:21 08:30', 'javier', 'reply', 'Sí, me pide la contraseña cada vez.'],
            ['+30 min', 'teresa', 'resolve', 'Eliminada y añadida de nuevo la cuenta con la autenticación moderna. Ya sincroniza.'],
        ], ['MOV-0002']);
        $this->ticket('wd:21 11:00', 'elena', 'other', 'request', 'Segundo monitor para el puesto de nóminas', 'Para revisar las nóminas me vendría muy bien un segundo monitor en mi puesto.', [
            ['+30 min', 'sergio', 'assign', ['group' => 'n1', 'to' => 'teresa', 'impact' => 'low', 'urgency' => 'low']],
            ['+10 min', 'teresa', 'reply', 'Hay un monitor disponible en el almacén. Te lo instalo mañana a primera hora.'],
            ['wd:20 09:05', 'teresa', 'link', 'MON-0004'],
            ['+15 min', 'teresa', 'resolve', 'Instalado el monitor MON-0004 en tu puesto.'],
            ['+40 min', 'elena', 'close'],
        ]);
        $this->ticket('wd:20 09:30', 'pablo', 'hardware', 'incident', 'El escáner de la planta 3 no envía al correo', 'Escaneo los albaranes y no llegan al correo; hasta ayer funcionaba.', [
            ['+30 min', 'teresa', 'take'],
            ['+5 min', 'teresa', 'link', 'IMP-0002'],
            ['+5 min', 'teresa', 'start'],
            ['+40 min', 'teresa', 'resolve', 'Actualizada la contraseña de la cuenta de correo del escáner.'],
        ]);
        $this->ticket('wd:19 14:10', 'carmen', 'access', 'request', 'Permisos de edición en el CRM', 'Ahora llevo las cuentas de la zona norte y necesito poder editar sus fichas en el CRM.', [
            ['+20 min', 'teresa', 'take'],
            ['+5 min', 'teresa', 'start'],
            ['+25 min', 'teresa', 'note', 'Sergio lo ha aprobado por correo.'],
            ['+10 min', 'teresa', 'resolve', 'Asignado el rol de edición para las cuentas de la zona norte.'],
            ['+50 min', 'carmen', 'close'],
        ]);
        $this->ticket('wd:18 08:05', 'raul', 'hardware', 'incident', 'No arranca el ordenador del muelle de carga', 'El ordenador no enciende y no podemos imprimir las etiquetas de los envíos.', [
            ['+15 min', 'teresa', 'take', ['urgency' => 'high']],
            ['+5 min', 'teresa', 'reply', 'Voy para allá.'],
            ['+2 h', 'teresa', 'resolve', 'La fuente de alimentación estaba averiada. Sustituida por una de repuesto.'],
            ['+20 min', 'raul', 'close'],
        ], ['ORD-0002']);
        $this->ticket('wd:17 16:00', 'ulises', 'access', 'request', 'Certificado digital para la sede electrónica', 'Necesito el certificado de representante para presentar los impuestos trimestrales.', [
            ['+20 min', 'teresa', 'take', ['impact' => 'low']],
            ['+5 min', 'teresa', 'pending', 'Tienes que pedir cita en la oficina de registro. Avísame cuando tengas el certificado y te lo instalo.'],
            ['wd:15 09:00', 'ulises', 'reply', 'Ya lo tengo. ¿Cuándo puedes pasar?'],
            ['+1 h', 'teresa', 'resolve', 'Certificado instalado en tu navegador y comprobado en la sede electrónica.'],
        ]);
        $this->ticket('wd:16 10:00', 'marta', 'software', 'incident', 'Excel se cierra al abrir el informe de tesorería', 'Excel se cierra sin aviso al abrir el informe de tesorería. Los demás archivos funcionan bien.', [
            ['+20 min', 'teresa', 'take'],
            ['+5 min', 'teresa', 'start'],
            ['+40 min', 'teresa', 'note', 'Reparado Office sin éxito. Parece algo del propio archivo.'],
            ['+25 min', 'sergio', 'assign', ['group' => 'n2']],
            ['+15 min', 'nicolas', 'take'],
            ['+5 min', 'nicolas', 'pending', '¿Puedes dejarme una copia del archivo en tu carpeta compartida?'],
            ['+40 min', 'marta', 'reply', 'Te la he dejado en la carpeta de Tesorería.'],
            ['+1 h', 'nicolas', 'resolve', 'El archivo tenía vínculos rotos a una ruta antigua y una macro sin firmar. Corregidos.'],
            ['+30 min', 'marta', 'close'],
        ]);
        $this->ticket('wd:14 09:15', 'javier', 'hardware', 'incident', 'La pantalla del portátil tiene una línea vertical', 'Ha aparecido una línea verde vertical en el centro de la pantalla.', [
            ['+15 min', 'lucia', 'take'],
            ['+5 min', 'lucia', 'start'],
            ['+10 min', 'lucia', 'pending', 'Lo enviamos a la garantía del fabricante. Suelen tardar unos tres días laborables.'],
            ['wd:11 12:00', 'lucia', 'start'],
            ['+5 min', 'lucia', 'resolve', 'Pantalla sustituida en garantía. Ya puedes recoger el portátil en Sistemas.'],
        ], ['POR-0005']);
        $this->ticket('wd:13 11:20', 'pablo', 'software', 'request', 'Licencia de AutoCAD LT', 'Necesito AutoCAD LT para revisar los planos de la nueva nave.', [
            ['+20 min', 'lucia', 'take', ['impact' => 'low', 'urgency' => 'low']],
            ['+5 min', 'lucia', 'pending', 'Necesito la aprobación de tu responsable para comprar la licencia.'],
            ['wd:12 09:00', 'pablo', 'reply', 'Aprobado. Te reenvío el correo de Raúl.'],
            ['wd:11 10:00', 'lucia', 'resolve', 'Licencia asignada e instalada en tu equipo.'],
        ]);
        $this->ticket('wd:12 15:00', 'ulises', 'software', 'incident', 'Outlook no muestra el calendario compartido de Finanzas', 'El calendario compartido del departamento ha desaparecido de Outlook.', [
            ['+10 min', 'lucia', 'take'],
            ['+5 min', 'lucia', 'start'],
            ['+45 min', 'lucia', 'resolve', 'Vuelto a añadir el calendario compartido con permisos de edición.'],
            ['+30 min', 'ulises', 'close'],
        ]);
        $this->ticket('wd:11 09:00', 'carmen', 'hardware', 'incident', 'El proyector de la sala Atlántico no detecta el portátil', 'Tengo una reunión con un cliente a las diez y el proyector no muestra la imagen.', [
            ['+10 min', 'lucia', 'take', ['urgency' => 'high']],
            ['+5 min', 'lucia', 'reply', 'Subo ahora con un adaptador.'],
            ['+30 min', 'lucia', 'resolve', 'Cambiado el adaptador HDMI de la sala. Funciona correctamente.'],
            ['+2 h', 'carmen', 'close'],
        ]);
        $this->ticket('wd:10 10:00', 'elena', 'access', 'request', 'Baja de los accesos de Isabel Prieto', 'Isabel Prieto termina su contrato pasado mañana. Hay que dar de baja sus accesos y recoger su portátil.', [
            ['+20 min', 'sergio', 'assign', ['to' => 'teresa']],
            ['+10 min', 'teresa', 'pending', 'Lo dejo preparado para su último día, a última hora.'],
            ['+5 min', 'teresa', 'note', 'Recoger el portátil POR-0008 y desactivar la cuenta el último día.'],
            ['wd:8 17:20', 'teresa', 'start'],
            ['+10 min', 'teresa', 'resolve', 'Cuenta desactivada y portátil devuelto al almacén.'],
            ['wd:7 09:00', 'elena', 'close'],
        ]);
        $this->ticket('wd:9 09:40', 'carmen', 'network', 'incident', 'No puedo conectarme a la VPN desde el hotel', 'Estoy de viaje y la VPN no conecta con la wifi del hotel.', [
            ['+5 min', 'assignee', 'assign', ['urgency' => 'high']],
            ['+5 min', 'assignee', 'start'],
            ['+5 min', 'assignee', 'reply', 'Prueba con el perfil alternativo por el puerto 443; te lo acabo de enviar por correo.'],
            ['+40 min', 'assignee', 'resolve', 'Conectada con el perfil alternativo. La red del hotel bloqueaba el puerto habitual.'],
        ]);
        $this->ticket('wd:7 10:30', 'raul', 'hardware', 'request', 'Teclado y ratón para el nuevo puesto del almacén', 'Hemos montado un puesto más en el muelle y le falta el teclado y el ratón.', [
            ['+20 min', 'lucia', 'take', ['impact' => 'low']],
            ['+5 min', 'lucia', 'start'],
            ['+30 min', 'lucia', 'link', 'PER-0003'],
            ['+5 min', 'lucia', 'resolve', 'Entregado el kit de teclado y ratón PER-0003.'],
            ['+30 min', 'raul', 'close'],
        ]);
        $this->ticket('wd:6 13:00', 'marta', 'hardware', 'incident', 'La impresora de la planta 2 imprime con manchas', 'Todas las hojas salen con una franja gris en el margen izquierdo.', [
            ['+20 min', 'teresa', 'take'],
            ['+5 min', 'teresa', 'link', 'IMP-0001'],
            ['+5 min', 'teresa', 'start'],
            ['+1 h', 'teresa', 'resolve', 'Sustituido el tóner y limpiado el rodillo de transferencia.'],
        ]);
        $this->ticket('wd:5 09:10', 'pablo', 'hardware', 'incident', 'El lector de códigos de barras no lee algunas etiquetas', 'Las etiquetas del proveedor nuevo no se leen; las demás sí.', [
            ['+20 min', 'lucia', 'take', ['impact' => 'low']],
            ['+10 min', 'lucia', 'start'],
            ['+5 min', 'lucia', 'pending', '¿Me envías una foto de una de esas etiquetas? Puede que usen un formato que el lector no tiene activado.'],
        ]);
        $this->ticket('wd:4 10:00', 'javier', 'software', 'request', 'Instalar Teams en el móvil de empresa', 'Quiero atender las reuniones desde el móvil cuando estoy con clientes.', [
            ['+15 min', 'lucia', 'take'],
            ['+5 min', 'lucia', 'start'],
            ['+25 min', 'lucia', 'resolve', 'Instalado Teams y configurada tu cuenta en el móvil.'],
        ]);
        $this->ticket('wd:3 08:45', 'elena', 'software', 'incident', 'La aplicación de nóminas da error al exportar a PDF', 'Al exportar las nóminas a PDF aparece «Error 0x80004005» y no se genera el archivo.', [
            ['+15 min', 'sergio', 'assign', ['group' => 'n2', 'to' => 'nicolas', 'urgency' => 'high']],
            ['+10 min', 'nicolas', 'start'],
            ['+20 min', 'nicolas', 'note', 'Reproducido. Es un fallo conocido de la versión 4.2; el proveedor tiene un parche.'],
            ['+5 min', 'nicolas', 'pending', 'Es un fallo de la aplicación. Hemos pedido el parche al proveedor y te avisamos en cuanto lo instalemos.'],
        ]);
        $this->ticket('wd:3 12:00', 'raul', 'hardware', 'incident', 'El ordenador del muelle de carga se reinicia solo', 'Se reinicia varias veces al día, sobre todo al imprimir etiquetas.', [
            ['+10 min', 'teresa', 'take', ['urgency' => 'high']],
            ['+5 min', 'teresa', 'start'],
            ['+1 h', 'teresa', 'resolve', 'Actualizada la BIOS y sustituida la pila de la placa. Sin reinicios desde entonces.'],
            ['+30 min', 'raul', 'close'],
        ], ['ORD-0002']);
        $this->ticket('wd:2 16:10', 'carmen', 'hardware', 'incident', 'El portátil se queda sin batería en dos horas', 'Con un uso normal la batería apenas dura dos horas.', [
            ['+20 min', 'lucia', 'take', ['impact' => 'low']],
            ['+5 min', 'lucia', 'reply', 'Revisa que no tengas activado el modo de máximo rendimiento. Mañana lo miramos juntas.'],
            ['wd:1 09:30', 'lucia', 'start'],
            ['+40 min', 'lucia', 'resolve', 'Recalibrada la batería y activado el modo de ahorro. Su estado es del 92 %.'],
        ], ['POR-0007']);
        // El usuario indica su portátil al abrir el ticket (es uno de sus equipos).
        $this->ticket('wd:1 10:05', 'ulises', 'software', 'incident', 'El portátil tarda mucho en arrancar', 'Desde la última actualización tarda más de cinco minutos en mostrar el escritorio.', [
            ['+15 min', 'teresa', 'take'],
            ['+5 min', 'teresa', 'start'],
            ['+1 h', 'teresa', 'resolve', 'Desactivados los programas de inicio innecesarios. Ahora arranca en menos de un minuto.'],
        ], ['POR-0001']);

        // Hoy. El acceso (P2, 8 h para resolver) lleva 9 h abierto: SLA incumplido.
        $this->ticket('ago:540', 'ulises', 'access', 'request', 'Acceso a la carpeta compartida de Cierre contable', 'Necesito permisos de lectura y escritura para preparar el cierre del trimestre.', [
            ['+20 min', 'teresa', 'take', ['impact' => 'high', 'urgency' => 'medium']],
            ['+5 min', 'teresa', 'start'],
            ['+2 h', 'teresa', 'note', 'Pendiente de la aprobación de tu responsable.'],
            ['+5 min', 'teresa', 'reply', 'Lo estoy tramitando. Te aviso en cuanto tengas acceso.'],
        ]);
        $this->ticket('ago:420', 'javier', 'software', 'request', 'Migrar las plantillas de presupuestos a la nueva versión de Office', 'Las macros de las plantillas de presupuestos fallan desde la actualización de Office.', [
            ['+25 min', 'sergio', 'assign', ['group' => 'n2', 'to' => 'nicolas', 'impact' => 'low']],
            ['+30 min', 'nicolas', 'start'],
            ['+2 h', 'nicolas', 'reply', 'He corregido dos de las cinco plantillas; mañana termino el resto.'],
        ]);
        $this->ticket('ago:300', 'marta', 'access', 'request', 'Acceso de lectura al módulo de tesorería del ERP', 'Necesito consultar los movimientos bancarios desde el ERP para la conciliación.', [
            ['+20 min', 'lucia', 'take'],
            ['+10 min', 'lucia', 'start'],
            ['+15 min', 'lucia', 'note', 'Pendiente de la autorización de Dirección Financiera.'],
        ]);
        // La impresora (P3, 4 h para responder) lleva 3 h 30 min sin respuesta: en riesgo.
        // Teresa la vincula y la impresora se envía a reparar, pero nadie ha contestado aún.
        $this->ticket('ago:210', 'ulises', 'hardware', 'incident', 'La impresora de la segunda planta no imprime', 'Los trabajos se quedan en cola y la impresora muestra el aviso «Error 50.4».', [
            ['+10 min', 'teresa', 'link', 'IMP-0001'],
        ]);
        $this->ticket('ago:150', 'javier', 'network', 'incident', 'Sin Internet en la planta 3', 'No hay conexión en ninguno de los puestos de la planta 3.', [
            ['+5 min', 'assignee', 'assign', ['impact' => 'high', 'urgency' => 'high']],
            ['+3 min', 'assignee', 'start'],
            ['+5 min', 'assignee', 'pending', 'Hay una avería del operador en la zona. Hemos activado la línea de respaldo, que puede ir más lenta hasta que la reparen.'],
        ]);
        // Redes reparte automáticamente: va al miembro con menos tickets abiertos.
        $this->ticket('ago:90', 'teresa', 'network', 'incident', 'Cortes de wifi en la sala de reuniones', 'La conexión se cae cada pocos minutos durante las videollamadas.');
        $this->ticket('ago:45', 'pablo', 'access', 'incident', 'Cuenta bloqueada tras cambiar la contraseña', 'He cambiado la contraseña esta mañana y ahora me dice que la cuenta está bloqueada.');
        $this->ticket('ago:25', 'carmen', 'other', 'request', 'Equipo de videoconferencia para la sala Atlántico el jueves', 'El jueves tenemos una presentación con un cliente en remoto y necesitamos la cámara y el micrófono de la sala.');
    }

    /**
     * Un ticket y lo que le pasa después, paso a paso. Lo abre el solicitante.
     *
     * @param list<array{0: string, 1: string, 2: string, 3?: string|array<string, string>}> $steps [cuándo, quién, qué, dato]
     * @param list<string> $assets equipos del solicitante indicados al abrirlo
     */
    private function ticket(string $at, string $requester, string $category, string $type, string $title, string $description, array $steps = [], array $assets = []): void
    {
        $index = count($this->ticketIds);
        $this->ticketIds[] = 0;

        $previous = $this->time($at);
        $this->at($previous, function () use ($index, $requester, $category, $type, $title, $description, $assets): void {
            $this->ticketIds[$index] = (int) $this->tickets->create($this->actor($this->people[$requester]), new Input([
                'type' => $type,
                'title' => $title,
                'description' => $description,
                'categoryId' => $this->categories[$category],
            ] + ($assets === [] ? [] : ['assetIds' => array_map(fn(string $code): int => $this->assetIds[$code], $assets)])), $this->client)['id'];
        });

        foreach ($steps as $step) {
            $previous = $this->time($step[0], $previous);
            $this->at($previous, fn() => $this->step($this->ticketIds[$index], $step[1], $step[2], $step[3] ?? null));
        }
    }

    /**
     * @param string|array<string, string>|null $data
     */
    private function step(int $ticketId, string $who, string $what, string|array|null $data): void
    {
        $actor = $this->actor($who === 'assignee' ? $this->assigneeOf($ticketId) : $this->people[$who]);
        $text = is_string($data) ? $data : null;
        $fields = is_array($data) ? $data : [];
        $status = fn(string $status): array => $this->tickets->changeStatus($actor, $ticketId, new Input(['status' => $status] + ($text !== null ? ['comment' => $text] : [])), $this->client);

        match ($what) {
            'take' => $this->tickets->update($actor, $ticketId, new Input(['assigneeId' => $actor->id()] + $fields), $this->client),
            'assign' => $this->tickets->update($actor, $ticketId, new Input($this->assignment($fields)), $this->client),
            'start' => $status('in_progress'),
            'pending' => $status('pending'),
            'resolve' => $status('resolved'),
            'reopen' => $status('reopened'),
            'close' => $status('closed'),
            'reply', 'note' => $this->tickets->comment($actor, $ticketId, new Input(['body' => $text, 'internal' => $what === 'note']), $this->client),
            'link' => $this->ticketAssets->link($actor, $ticketId, new Input(['assetId' => $this->assetIds[(string) $text]]), $this->client),
            default => throw new LogicException(sprintf('Paso de demostración desconocido: %s', $what)),
        };
    }

    /**
     * Traduce las claves de la demostración (persona y grupo) a los campos de la API.
     *
     * @param array<string, string> $fields
     *
     * @return array<string, int|string>
     */
    private function assignment(array $fields): array
    {
        $input = array_intersect_key($fields, ['impact' => true, 'urgency' => true]);
        if (isset($fields['group'])) {
            $input['groupId'] = $this->groups[$fields['group']];
        }
        if (isset($fields['to'])) {
            $input['assigneeId'] = $this->people[$fields['to']];
        }

        return $input;
    }

    // ---------------------------------------------------------------- línea temporal

    private function at(DateTimeImmutable $at, Closure $run): void
    {
        if ($at > $this->end) {
            throw new LogicException(sprintf('Suceso de demostración en el futuro: %s', $at->format(self::FORMAT)));
        }

        $this->events[] = ['at' => $at, 'run' => $run];
    }

    /**
     * Ejecuta los sucesos en orden cronológico (los simultáneos, en el orden en que se
     * definieron) y, entre medias, las tareas periódicas del worker.
     */
    private function play(): void
    {
        usort($this->events, static fn(array $a, array $b): int => $a['at'] <=> $b['at']);

        foreach ($this->events as ['at' => $at, 'run' => $run]) {
            $this->advanceTo($at);
            $run();
        }

        $this->advanceTo($this->end);
        $this->runScheduledTasks();
    }

    private function advanceTo(DateTimeImmutable $at): void
    {
        while ($this->nextTick <= $at) {
            $this->clock->set($this->nextTick);
            $this->runScheduledTasks();
            $this->nextTick = $this->nextTick->modify(sprintf('+%d minutes', self::TICK_MINUTES));
        }

        $this->clock->set($at);
    }

    private function runScheduledTasks(): void
    {
        $this->slaMonitor->run();
        $this->autoClose->run();
    }

    /**
     * Las notificaciones de hace más de dos días ya se leyeron y los correos de hace más
     * de doce horas ya se enviaron: el worker real solo envía los de la última jornada.
     */
    private function settle(): void
    {
        $this->pdo->prepare('UPDATE notifications SET read_at = created_at + INTERVAL 1 HOUR WHERE read_at IS NULL AND created_at < ?')
            ->execute([$this->end->modify('-2 days')->format(self::FORMAT)]);
        $this->pdo->prepare('DELETE FROM jobs WHERE created_at < ?')->execute([$this->end->modify('-12 hours')->format(self::FORMAT)]);
    }

    /**
     * «wd:N HH:MM» (N días laborables antes de hoy, hora de Madrid), «ago:M» (M minutos
     * antes de ahora) o «+N min» / «+N h» (después del paso anterior).
     */
    private function time(string $spec, ?DateTimeImmutable $previous = null): DateTimeImmutable
    {
        if (preg_match('/^wd:(\d+) (\d{2}):(\d{2})$/', $spec, $match) === 1 && (int) $match[1] > 0) {
            $day = $this->end->setTimezone(new DateTimeZone(self::TIMEZONE))->setTime(0, 0);
            for ($left = (int) $match[1]; $left > 0;) {
                $day = $day->modify('-1 day');
                if ((int) $day->format('N') <= 5) {
                    --$left;
                }
            }
            $at = $day->setTime((int) $match[2], (int) $match[3]);
        } elseif (preg_match('/^ago:(\d+)$/', $spec, $match) === 1) {
            $at = $this->end->modify(sprintf('-%d minutes', (int) $match[1]));
        } elseif ($previous !== null && preg_match('/^\+(\d+) (min|h)$/', $spec, $match) === 1) {
            $at = $previous->modify(sprintf('+%d %s', (int) $match[1], $match[2] === 'h' ? 'hours' : 'minutes'));
        } else {
            throw new LogicException(sprintf('Fecha de demostración no válida: %s', $spec));
        }

        $at = $at->setTimezone(new DateTimeZone('UTC'));
        if ($previous !== null && $at < $previous) {
            throw new LogicException(sprintf('Paso de demostración anterior al previo: %s', $spec));
        }

        return $at;
    }

    // ---------------------------------------------------------------- utilidades

    private function stamp(): string
    {
        return $this->clock->now()->format(self::FORMAT);
    }

    private function assigneeOf(int $ticketId): int
    {
        $statement = $this->pdo->prepare('SELECT assignee_id FROM tickets WHERE id = ?');
        $statement->execute([$ticketId]);
        $assignee = $statement->fetchColumn();

        return is_numeric($assignee) ? (int) $assignee : throw new LogicException(sprintf('El ticket %d no tiene responsable.', $ticketId));
    }

    private function user(string $key): AuthenticatedUser
    {
        return $this->authenticated($this->people[$key]);
    }

    private function actor(int $userId): TicketActor
    {
        return $this->tickets->actor($this->authenticated($userId));
    }

    private function authenticated(int $userId): AuthenticatedUser
    {
        return $this->userRepository->findAuthenticated($userId) ?? throw new LogicException('Usuario de demostración no encontrado.');
    }
}
