<?php

declare(strict_types=1);

use Boundwize\StructArmed\Architecture;
use Boundwize\StructArmed\Preset\Preset;
use Boundwize\StructArmed\Rule\Rules\Layer\MayNotDependOnRule;

// Paths resolve against the project root, where `composer structarmed` runs, not against this file.
return Architecture::define()
    ->baseline('vendor-bin/structarmed/structarmed-baseline.php')
    ->withPresets(
        Preset::PSR4(sourcePaths: ['src/']),
        Preset::CODEQUALITY(sourcePaths: ['src/']),
    )

    // The root namespace is split by role: the entry points, the contracts every layer may see,
    // and the classes that belong to the layer of the same topic.
    ->layerPattern('Facade', '/^Cycle\\\\ORM\\\\(?:EntityManager|Factory|ORM|Schema|Transaction)$/')
    ->layerPattern('Contract', '/^Cycle\\\\ORM\\\\(?:\w+Interface|Options|Relation)$/')
    ->layerPattern('Collection', '/^Cycle\\\\ORM\\\\Collection\\\\/')
    ->layerPattern('Command', '/^Cycle\\\\ORM\\\\Command\\\\/')
    ->layerPattern('Config', '/^Cycle\\\\ORM\\\\Config\\\\/')
    ->layerPattern('Exception', '/^Cycle\\\\ORM\\\\Exception\\\\/')
    ->layerPattern('Heap', '/^Cycle\\\\ORM\\\\Heap\\\\/')
    ->layerPattern('Mapper', '/^Cycle\\\\ORM\\\\Mapper\\\\/')
    ->layerPattern('Parser', '/^Cycle\\\\ORM\\\\Parser\\\\/')
    ->layerPattern('Reference', '/^Cycle\\\\ORM\\\\Reference\\\\/')
    ->layerPattern('Relation', '/^Cycle\\\\ORM\\\\(?:Relation\\\\|RelationMap$)/')
    ->layerPattern('Schema', '/^Cycle\\\\ORM\\\\Schema\\\\/')
    ->layerPattern('Select', '/^Cycle\\\\ORM\\\\(?:Select\\\\|Select$|Iterator$)/')
    ->layerPattern('Service', '/^Cycle\\\\ORM\\\\Service\\\\/')
    ->layerPattern('UnitOfWork', '/^Cycle\\\\ORM\\\\Transaction\\\\/')

    // Narrower layers inside `Relation`, for the rules below. Everything that is not an interface counts as
    // an implementation, except the helpers that are not relations.
    ->layerPattern('RelationMap', '/^Cycle\\\\ORM\\\\RelationMap$/')
    ->layerPattern('RelationImplementation', '/^Cycle\\\\ORM\\\\Relation\\\\/', [
        '/Interface$/',
        '/\\\\(?:BulkLoader|SpecialValue)$/',
    ])

    // A dependency on a layer missing from the list is a violation. `Facade` and `Contract` have no entry:
    // the first wires every layer together, the signatures of the second name the types of every layer.
    ->ruleset([
        'Exception' => [],
        'Reference' => [],
        'Schema' => [],
        'Collection' => ['Exception'],
        'Parser' => ['Exception'],
        'Heap' => ['Reference'],
        'Command' => ['Contract', 'Exception', 'Heap', 'Schema'],
        'Select' => ['Contract', 'Exception', 'Heap', 'Parser', 'Service'],
        'Service' => ['Contract', 'Exception', 'Heap', 'Parser', 'Reference', 'Relation', 'Select'],
        'Mapper' => ['Command', 'Contract', 'Exception', 'Heap', 'Parser', 'Reference', 'Relation', 'Select', 'Service'],
        'Relation' => ['Collection', 'Command', 'Contract', 'Exception', 'Heap', 'Parser', 'Reference', 'Select', 'Service', 'UnitOfWork'],
        'UnitOfWork' => ['Command', 'Contract', 'Exception', 'Heap', 'Reference', 'Relation', 'Service'],
        'Config' => ['Contract', 'Exception', 'Relation', 'Select'],
    ])
    ->rule('contract.must_not_depend_on_facade', new MayNotDependOnRule(from: 'Contract', to: 'Facade'))
    ->rule(
        'relation_map.must_not_depend_on_relation_implementation',
        new MayNotDependOnRule(from: 'RelationMap', to: 'RelationImplementation'),
    );
