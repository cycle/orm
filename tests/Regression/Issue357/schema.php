<?php

declare(strict_types=1);

use Cycle\ORM\Mapper\Mapper;
use Cycle\ORM\Relation;
use Cycle\ORM\SchemaInterface as Schema;
use Cycle\ORM\Select\Repository;
use Cycle\ORM\Select\Source;
use Cycle\ORM\Tests\Regression\Issue357\Entity\Article;
use Cycle\ORM\Tests\Regression\Issue357\Entity\Editor;
use Cycle\ORM\Tests\Regression\Issue357\Entity\Label;
use Cycle\ORM\Tests\Regression\Issue357\Entity\Translation;
use Cycle\ORM\Tests\Regression\Issue357\Entity\TranslationLabel;
use Cycle\ORM\Tests\Regression\Issue357\Entity\User;

$entity = static fn(string $class, array $columns, array $relations = []): array => [
    Schema::ENTITY => $class,
    Schema::MAPPER => Mapper::class,
    Schema::SOURCE => Source::class,
    Schema::REPOSITORY => Repository::class,
    Schema::DATABASE => 'default',
    Schema::TABLE => $class::ROLE,
    Schema::PRIMARY_KEY => ['id'],
    Schema::FIND_BY_KEYS => ['id'],
    Schema::COLUMNS => \array_combine($columns, $columns),
    Schema::RELATIONS => $relations,
    Schema::TYPECAST => ['id' => 'int'],
    Schema::SCHEMA => [],
];

$relation = static fn(int $type, string $target, array $schema): array => [
    Relation::TYPE => $type,
    Relation::TARGET => $target,
    Relation::COLLECTION_TYPE => 'array',
    Relation::LOAD => Relation::LOAD_PROMISE,
    Relation::SCHEMA => $schema + [
        Relation::CASCADE => true,
        Relation::NULLABLE => false,
        Relation::WHERE => [],
        Relation::ORDER_BY => [],
    ],
];

return [
    User::ROLE => $entity(User::class, ['id', 'name'], [
        'publishedArticlesOfCurrentYear' => $relation(Relation::HAS_MANY, Article::ROLE, [
            Relation::INNER_KEY => ['id'],
            Relation::OUTER_KEY => ['user_id'],
        ]),
    ]),
    Editor::ROLE => [
        Schema::PARENT => User::ROLE,
        Schema::PARENT_KEY => 'id',
    ] + $entity(Editor::class, ['id', 'department']),
    Article::ROLE => $entity(Article::class, ['id', 'title', 'user_id'], [
        'translationsToOtherLanguages' => $relation(Relation::HAS_MANY, Translation::ROLE, [
            Relation::INNER_KEY => ['id'],
            Relation::OUTER_KEY => ['article_id'],
        ]),
    ]),
    Translation::ROLE => $entity(Translation::class, ['id', 'language', 'article_id', 'translator_id', 'editor_id'], [
        'translator' => $relation(Relation::BELONGS_TO, User::ROLE, [
            Relation::INNER_KEY => ['translator_id'],
            Relation::OUTER_KEY => ['id'],
        ]),
        'editor' => $relation(Relation::BELONGS_TO, Editor::ROLE, [
            Relation::INNER_KEY => ['editor_id'],
            Relation::OUTER_KEY => ['id'],
        ]),
        'labels' => $relation(Relation::MANY_TO_MANY, Label::ROLE, [
            Relation::THROUGH_ENTITY => TranslationLabel::ROLE,
            Relation::INNER_KEY => ['id'],
            Relation::OUTER_KEY => ['id'],
            Relation::THROUGH_INNER_KEY => ['translation_id'],
            Relation::THROUGH_OUTER_KEY => ['label_id'],
            Relation::ORDER_BY => ['id' => 'ASC'],
        ]),
    ]),
    Label::ROLE => $entity(Label::class, ['id', 'name']),
    TranslationLabel::ROLE => $entity(TranslationLabel::class, ['id', 'translation_id', 'label_id']),
];
