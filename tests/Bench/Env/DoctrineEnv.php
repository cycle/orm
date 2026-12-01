<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench\Env;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * Doctrine ORM lives in `vendor-bin/doctrine`: `composer bin doctrine install`.
 */
final class DoctrineEnv
{
    private const AUTOLOAD = __DIR__ . '/../../../vendor-bin/doctrine/vendor/autoload.php';

    private static ?EntityManager $em = null;

    public static function em(): EntityManager
    {
        return self::$em ??= self::create();
    }

    private static function create(): EntityManager
    {
        \is_file(self::AUTOLOAD) or throw new \RuntimeException(
            'Doctrine ORM is not installed, run `composer bin doctrine install`.',
        );
        require_once self::AUTOLOAD;

        $config = ORMSetup::createAttributeMetadataConfig(
            paths: [\dirname(__DIR__) . '/Fixture/Doctrine'],
            cache: new ArrayAdapter(0, false),
        );
        $config->enableNativeLazyObjects(true);

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
        Dataset::load(static fn(string $sql): int|string => $connection->executeStatement($sql));

        $em = new EntityManager($connection, $config);
        // Metadata and DQL parsing are cached in production: pay for them once, outside the measurements.
        foreach ($em->getMetadataFactory()->getAllMetadata() as $_) {
        }

        return $em;
    }
}
