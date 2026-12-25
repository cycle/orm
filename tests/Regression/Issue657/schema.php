<?php

declare(strict_types=1);

use Cycle\ORM\Mapper\Mapper;
use Cycle\ORM\Relation;
use Cycle\ORM\SchemaInterface as Schema;
use Cycle\ORM\Select\Repository;
use Cycle\ORM\Select\Source;
use Cycle\ORM\Tests\Regression\Issue657\Entity\Address;
use Cycle\ORM\Tests\Regression\Issue657\Entity\Order;

return [
    Order::ROLE => [
        Schema::ENTITY => Order::class,
        Schema::MAPPER => Mapper::class,
        Schema::SOURCE => Source::class,
        Schema::REPOSITORY => Repository::class,
        Schema::DATABASE => 'default',
        Schema::TABLE => 'orders',
        Schema::PRIMARY_KEY => 'id',
        Schema::COLUMNS => ['id' => 'id'],
        Schema::TYPECAST => ['id' => 'int'],
        Schema::RELATIONS => [
            'address' => [
                Relation::TYPE => Relation::EMBEDDED,
                Relation::TARGET => Address::ROLE,
                Relation::LOAD => Relation::LOAD_EAGER,
                Relation::SCHEMA => [],
            ],
        ],
        Schema::SCHEMA => [],
    ],
    // An embeddable compiled from #[Embeddable] has no primary key either.
    Address::ROLE => [
        Schema::ENTITY => Address::class,
        Schema::MAPPER => Mapper::class,
        Schema::DATABASE => 'default',
        Schema::TABLE => 'orders',
        Schema::PRIMARY_KEY => null,
        Schema::COLUMNS => ['city' => 'city', 'zip' => 'zip'],
        Schema::RELATIONS => [],
        Schema::SCHEMA => [],
    ],
];
