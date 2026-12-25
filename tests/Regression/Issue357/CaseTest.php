<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue357;

use Cycle\ORM\Select;
use Cycle\ORM\Tests\Regression\Issue357\Entity\Article;
use Cycle\ORM\Tests\Regression\Issue357\Entity\Editor;
use Cycle\ORM\Tests\Regression\Issue357\Entity\Label;
use Cycle\ORM\Tests\Regression\Issue357\Entity\Translation;
use Cycle\ORM\Tests\Regression\Issue357\Entity\TranslationLabel;
use Cycle\ORM\Tests\Regression\Issue357\Entity\User;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * PostgreSQL cuts identifiers to 63 bytes, so the generated aliases of deep relations must differ before that point.
 */
final class CaseTest extends OrmTestCase
{
    private const TRANSLATIONS = 'publishedArticlesOfCurrentYear.translationsToOtherLanguages';

    /** Takes all 63 bytes, so any prefix or suffix goes over the limit. */
    private const LONG_ALIAS = 'alias_that_takes_all_of_the_sixty_three_bytes_postgres_can_keep';

    #[Test]
    public function testFilterByDeepRelations(): void
    {
        $select = (new Select($this->orm, User::class))
            ->where(self::TRANSLATIONS . '.translator.name', 'Bob')
            ->where(self::TRANSLATIONS . '.editor.department', 'News')
            ->where(self::TRANSLATIONS . '.labels.name', 'ready')
            ->orderBy(self::TRANSLATIONS . '.language');

        Assert::same($select->fetchOne()?->name, 'Alice');
        Assert::null($select->where(self::TRANSLATIONS . '.labels.name', 'draft')->fetchOne());
    }

    #[Test]
    #[DataSet([Select::SINGLE_QUERY])]
    #[DataSet([Select::OUTER_QUERY])]
    public function testLoadDeepRelations(int $method): void
    {
        $user = (new Select($this->orm, User::class))
            ->load(self::TRANSLATIONS, ['method' => $method])
            ->load(self::TRANSLATIONS . '.translator', ['method' => $method])
            ->load(self::TRANSLATIONS . '.editor', ['method' => $method])
            ->load(self::TRANSLATIONS . '.labels', ['method' => $method])
            ->wherePK(1)
            ->fetchOne();

        $translation = $user->publishedArticlesOfCurrentYear[0]->translationsToOtherLanguages[0];

        Assert::same($translation->language, 'fr');
        Assert::same($translation->translator->name, 'Bob');
        Assert::same($translation->editor->name, 'Carol');
        Assert::same($translation->editor->department, 'News');
        Assert::same($this->labels($translation), ['ready', 'checked']);
    }

    #[Test]
    public function testLoadUsingJoinedRelationWithLongAlias(): void
    {
        $translations = (new Select($this->orm, Translation::class))
            ->with('labels', ['as' => self::LONG_ALIAS, 'where' => ['name' => 'ready']])
            ->load('labels', ['using' => self::LONG_ALIAS])
            ->fetchAll();

        Assert::count($translations, 1);
        Assert::same($this->labels($translations[0]), ['ready']);
    }

    #[Test]
    public function testJoinHierarchiesWithLongAliases(): void
    {
        $translation = (new Select($this->orm, Translation::class))
            ->load('translator', ['method' => Select::SINGLE_QUERY, 'as' => \substr(self::LONG_ALIAS, 0, -1) . '1'])
            ->load('editor', ['method' => Select::SINGLE_QUERY, 'as' => \substr(self::LONG_ALIAS, 0, -1) . '2'])
            ->fetchOne();

        Assert::same($translation?->translator->name, 'Bob');
        Assert::same($translation->editor->department, 'News');
    }

    #[Test]
    public function testShortAliasOfJoinedHierarchyIsKept(): void
    {
        $sql = (new Select($this->orm, Translation::class))
            ->load('editor', ['method' => Select::SINGLE_QUERY])
            ->sqlStatement();

        Assert::string($sql)->contains('sq_l_translation_editor');
    }

    #[Test]
    public function testLongAliasOfJoinedHierarchyIsCut(): void
    {
        $sql = (new Select($this->orm, Translation::class))
            ->load('editor', ['method' => Select::SINGLE_QUERY, 'as' => self::LONG_ALIAS])
            ->sqlStatement();

        Assert::string($sql)->contains('sq_alias_that_takes_all_of_the_sixty_three_bytes_postg_fc5144d6');
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTables();
        $this->fillData();

        $this->loadSchema(__DIR__ . '/schema.php');
    }

    /**
     * @return list<non-empty-string>
     */
    private function labels(Translation $translation): array
    {
        return \array_map(static fn(Label $label): string => $label->name, $translation->labels);
    }

    private function makeTables(): void
    {
        $this->makeTable(User::ROLE, ['id' => 'primary', 'name' => 'string']);
        $this->makeTable(Editor::ROLE, ['id' => 'integer', 'department' => 'string'], pk: ['id']);
        $this->makeTable(Article::ROLE, ['id' => 'primary', 'title' => 'string', 'user_id' => 'int']);
        $this->makeTable(Translation::ROLE, [
            'id' => 'primary',
            'language' => 'string',
            'article_id' => 'int',
            'translator_id' => 'int',
            'editor_id' => 'int',
        ]);
        $this->makeTable(Label::ROLE, ['id' => 'primary', 'name' => 'string']);
        $this->makeTable(TranslationLabel::ROLE, ['id' => 'primary', 'translation_id' => 'int', 'label_id' => 'int']);
    }

    private function fillData(): void
    {
        $db = $this->getDatabase();
        $db->table(User::ROLE)->insertMultiple(['name'], [['Alice'], ['Bob'], ['Carol']]);
        $db->table(Editor::ROLE)->insertMultiple(['id', 'department'], [[3, 'News']]);
        $db->table(Article::ROLE)->insertMultiple(['title', 'user_id'], [['Hello', 1]]);
        $db->table(Translation::ROLE)->insertMultiple(
            ['language', 'article_id', 'translator_id', 'editor_id'],
            [['fr', 1, 2, 3]],
        );
        $db->table(Label::ROLE)->insertMultiple(['name'], [['ready'], ['checked'], ['draft']]);
        $db->table(TranslationLabel::ROLE)->insertMultiple(['translation_id', 'label_id'], [[1, 1], [1, 2]]);
    }
}
