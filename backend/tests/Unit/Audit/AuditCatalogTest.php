<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Audit;

use Leviair\Assets\Domain\Catalog;
use Leviair\Audit\ActorType;
use Leviair\Audit\AuditCatalog;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class AuditCatalogTest extends TestCase
{
    #[Test]
    public function toda_accion_que_se_registra_en_el_codigo_esta_en_el_catalogo(): void
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/src'));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            // ->record($actor, 'acción', 'entidad' | ->system('acción', 'entidad' | ->anonymous('acción', 'entidad'
            preg_match_all("/->(?:record\\(\\s*[^,]+,|system\\(|anonymous\\()\\s*'([a-z_]+\\.[a-z_]+)',\\s*'([a-z_]+)'/", $code, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $found[$match[1]] = $match[2];
            }
        }

        self::assertGreaterThan(30, count($found), 'El patrón encuentra las llamadas al registro');
        foreach ($found as $action => $entityType) {
            self::assertSame($entityType, AuditCatalog::entityTypeOf($action), "{$action} debe estar en el catálogo con la entidad {$entityType}");
        }

        // Las categorías de activos y las ubicaciones componen la acción con su entidad.
        foreach (Catalog::cases() as $catalog) {
            foreach (['created', 'updated', 'deleted'] as $verb) {
                self::assertSame($catalog->entity(), AuditCatalog::entityTypeOf($catalog->entity() . '.' . $verb));
            }
        }
    }

    #[Test]
    public function cada_modulo_coincide_con_su_entidad_salvo_el_acceso(): void
    {
        foreach (AuditCatalog::ACTIONS as $action => $entityType) {
            $module = AuditCatalog::moduleOf($action);
            self::assertSame($module === 'auth' ? 'user' : $module, $entityType, $action);
        }
    }

    #[Test]
    public function traduce_los_codigos_de_versiones_anteriores(): void
    {
        foreach (AuditCatalog::LEGACY_ACTIONS as $legacy => $current) {
            self::assertArrayHasKey($current, AuditCatalog::ACTIONS);
            self::assertArrayNotHasKey($legacy, AuditCatalog::ACTIONS);
            self::assertSame($current, AuditCatalog::canonical($legacy));
        }

        self::assertSame(['support_group.created', 'group.created'], AuditCatalog::storedCodes('support_group.created'));
        self::assertSame(['ticket.created'], AuditCatalog::storedCodes('ticket.created'));
        self::assertSame(['sla_policy.updated', 'sla.updated'], AuditCatalog::storedCodesOfModule('sla_policy'));
        self::assertSame(['sla_policy', 'priority'], AuditCatalog::storedEntityTypes('sla_policy'));
        self::assertSame('sla_policy', AuditCatalog::canonicalEntityType('priority'));
        self::assertSame('sla_policy', AuditCatalog::moduleOf('sla.updated'));
    }

    #[Test]
    public function el_origen_de_las_entradas_antiguas_se_deduce_del_autor(): void
    {
        self::assertSame(ActorType::System, ActorType::resolve(null, null));
        self::assertSame(ActorType::User, ActorType::resolve(null, 7));
        self::assertSame(ActorType::Anonymous, ActorType::resolve('anonymous', null));
    }
}
