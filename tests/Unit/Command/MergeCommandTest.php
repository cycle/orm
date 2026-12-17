<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Unit\Command;

use Cycle\Database\Database;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\Command\CommandInterface;
use Cycle\ORM\Command\Database\Insert;
use Cycle\ORM\Command\Database\Update;
use Cycle\ORM\Command\Special\MergeCommand;
use Cycle\ORM\Command\Special\Sequence;
use Cycle\ORM\Command\Special\WrappedCommand;
use Cycle\ORM\Command\Special\WrappedStoreCommand;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\Heap\State;
use Cycle\ORM\MapperInterface;
use Cycle\ORM\Schema\GeneratedField;
use Cycle\ORM\Transaction\Runner;
use Cycle\Testing\Database\Memory;
use Mockery as m;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;

#[Test]
final class MergeCommandTest
{
    public function primaryCommandMustStoreData(): void
    {
        Expect::exception(\InvalidArgumentException::class);

        new MergeCommand(WrappedCommand::wrapCommand(m::mock(CommandInterface::class)));
    }

    public function primaryCommandIsTakenFromSequence(): void
    {
        $primary = $this->insert($this->db());

        $command = new MergeCommand(new Sequence($primary));

        Assert::same($command->getPrimaryCommand(), $primary);
    }

    public function primaryCommandIsTakenFromAnotherMerge(): void
    {
        $primary = $this->insert($this->db());

        $command = new MergeCommand(new MergeCommand($primary));

        Assert::same($command->getPrimaryCommand(), $primary);
    }

    public function stateComesFromPrimaryCommand(): void
    {
        $db = $this->db();
        $primary = $this->insert($db);
        $command = new MergeCommand($primary);

        Assert::true($command->isReady());
        Assert::false($command->isExecuted());
        Assert::same($command->getDatabase(), $db);

        $command->execute();

        Assert::false($primary->isExecuted());
    }

    public function addedCommandsAreCounted(): void
    {
        $command = new MergeCommand($this->insert($this->db()));
        $child = $this->insert($this->db());

        $command->addCommand($child);

        Assert::same($command->getCommands(), [$child]);
        Assert::count($command, 1);
    }

    public function mergesSameDatabaseColumnsWithoutYieldingTheChildAgain(): void
    {
        $db = $this->db();
        $primary = $this->insert($db, ['id' => 1]);
        $child = $this->insert($db, ['name' => 'merged']);
        $foreign = $this->insert($this->db(), ['name' => 'foreign']);
        $command = new MergeCommand($primary);
        $command->addCommand($child);
        $command->addCommand($foreign);

        Assert::same(\iterator_to_array($command), [$primary, $foreign]);
        Assert::same($primary->getStoreData(), ['name' => 'merged', 'id' => 1]);
        Assert::same($child->getDatabase(), $db);
    }

    public function updatesWithoutKnownDatabaseAreNotMerged(): void
    {
        // An update without state changes reports no database, even if it has columns to write
        $primary = $this->update($this->db(), new State(Node::MANAGED, []));
        $primary->registerColumn('name', 'primary');
        $child = $this->update($this->db(), new State(Node::MANAGED, []));
        $child->registerColumn('email', 'child');
        $command = new MergeCommand($primary);
        $command->addCommand($child);

        Assert::same(\iterator_to_array($command), [$primary, $child]);
        Assert::same($primary->getStoreData(), ['name' => 'primary']);
        Assert::same($child->getStoreData(), ['email' => 'child']);
    }

    public function updateSharingStateWithPrimaryInsertIsMerged(): void
    {
        $db = $this->db();
        $state = new State(Node::NEW, ['name' => 'shared']);
        $primary = new Insert($db, 'table', $state, null);
        $child = $this->update($db, $state);
        $child->registerColumn('email', 'child');
        $command = new MergeCommand($primary);
        $command->addCommand($child);

        Assert::same(\iterator_to_array($command), [$primary]);
        Assert::same($primary->getStoreData(), ['email' => 'child', 'name' => 'shared']);
    }

    public function commandsOfAnotherDatabaseAreYieldedAfterPrimary(): void
    {
        $db = $this->db();
        $primary = $this->insert($this->db(), ['id' => 1]);
        $insert = $this->insert($db, ['name' => 'foreign']);
        $wrapped = WrappedStoreCommand::wrapStoreCommand($this->insert($db, ['name' => 'wrapped']));
        $command = new MergeCommand($primary);
        $command->addCommand($insert);
        $command->addCommand($wrapped);

        $commands = \iterator_to_array($command, false);

        Assert::same($commands, [$primary, $insert, $wrapped]);
        Assert::same($primary->getStoreData(), ['id' => 1]);
        Assert::same($insert->getDatabase(), $db);
    }

    public function commandsOfSequenceAreKept(): void
    {
        $db = $this->database();
        $primary = $this->insertInto($db, 'user', ['name' => 'child']);
        $sequence = (new Sequence($primary, false))->addCommand(
            $this->insertInto($db, 'profile', ['name' => 'parent']),
            WrappedStoreCommand::wrapStoreCommand($primary),
        );
        $command = new MergeCommand($sequence);
        $command->addCommand($this->insertInto($db, 'user', ['email' => 'merged']));

        $this->run($command);

        Assert::same($this->rows($db, 'profile'), [['name' => 'parent', 'email' => null]]);
        Assert::same($this->rows($db, 'user'), [['name' => 'child', 'email' => 'merged']]);
    }

    public function commandsOfAnotherMergeAreKept(): void
    {
        $db = $this->database();
        $inner = new MergeCommand($this->insertInto($db, 'user', ['name' => 'primary']));
        $inner->addCommand($this->insertInto($db, 'profile', ['name' => 'separate']));
        $command = new MergeCommand($inner);
        $command->addCommand($this->insertInto($db, 'user', ['email' => 'merged']));

        $this->run($command);

        Assert::same($this->rows($db, 'user'), [['name' => 'primary', 'email' => 'merged']]);
        Assert::same($this->rows($db, 'profile'), [['name' => 'separate', 'email' => null]]);
    }

    public function commandOfAnotherTableIsExecutedSeparately(): void
    {
        $db = $this->database();
        $command = new MergeCommand($this->insertInto($db, 'user', ['name' => 'user']));
        $command->addCommand($this->insertInto($db, 'profile', ['name' => 'profile']));

        $this->run($command);

        Assert::same($this->rows($db, 'user'), [['name' => 'user', 'email' => null]]);
        Assert::same($this->rows($db, 'profile'), [['name' => 'profile', 'email' => null]]);
    }

    public function updateOfAnotherRowIsExecutedSeparately(): void
    {
        $db = $this->database();
        $db->insert('user')->values([['id' => 1, 'name' => 'a'], ['id' => 2, 'name' => 'b']])->run();
        $command = new MergeCommand($this->updateOf($db, 1, ['name' => 'first']));
        $command->addCommand($this->updateOf($db, 1, ['email' => 'merged']));
        $command->addCommand($this->updateOf($db, 2, ['name' => 'second']));

        $runner = $this->run($command);

        Assert::count($runner, 2);
        Assert::same($this->rows($db, 'user'), [
            ['name' => 'first', 'email' => 'merged'],
            ['name' => 'second', 'email' => null],
        ]);
    }

    public function mergedCommandIsCompletedWithPrimary(): void
    {
        $db = $this->database();
        $state = new State(Node::SCHEDULED_INSERT, ['email' => 'merged']);
        $child = new Insert($db, 'user', $state, null);
        $command = new MergeCommand($this->insertInto($db, 'user', ['name' => 'primary']));
        $command->addCommand($child);

        $runner = Runner::innerTransaction();
        $runner->run($command);
        $runner->run($child);
        $runner->complete();

        Assert::true($child->isExecuted());
        Assert::same($state->getChanges(), []);
        Assert::same($state->getStatus(), Node::MANAGED);
        Assert::same($this->rows($db, 'user'), [['name' => 'primary', 'email' => 'merged']]);
    }

    public function mergedCommandIsNotCompletedWithoutPrimaryExecution(): void
    {
        $db = $this->db();
        $child = $this->insert($db, ['name' => 'merged']);
        $command = new MergeCommand($this->insert($db));
        $command->addCommand($child);

        \iterator_to_array($command, false);

        Assert::false($child->isExecuted());
    }

    public function commandIsNotMergedIntoExecutedPrimary(): void
    {
        $db = $this->database();
        $primary = $this->insertInto($db, 'user', ['name' => 'first']);
        $command = new MergeCommand($primary);
        $command->addCommand($this->insertInto($db, 'user', ['name' => 'late']));

        $this->run(new Sequence($primary));
        $this->run($command);

        Assert::same($this->rows($db, 'user'), [
            ['name' => 'first', 'email' => null],
            ['name' => 'late', 'email' => null],
        ]);
    }

    public function executedCommandIsNotWrittenAgain(): void
    {
        $db = $this->database();
        $child = $this->insertInto($db, 'user', ['email' => 'first']);
        $command = new MergeCommand($this->insertInto($db, 'user', ['name' => 'primary']));
        $command->addCommand($child);

        $this->run(new Sequence($child));
        $this->run($command);

        Assert::same($this->rows($db, 'user'), [
            ['name' => null, 'email' => 'first'],
            ['name' => 'primary', 'email' => null],
        ]);
    }

    public function appendixAloneDoesNotCauseInsert(): void
    {
        $db = $this->database();
        $child = $this->insertInto($db, 'user', []);
        $child->registerAppendix('name', 'appendix');
        $command = new MergeCommand($this->insertInto($db, 'user', []));
        $command->addCommand($child);

        $this->run($command);

        Assert::same($this->rows($db, 'user'), []);
    }

    public function appendixIsMergedWithData(): void
    {
        $db = $this->db();
        $primary = $this->insert($db);
        $insert = $this->insert($db, ['name' => 'insert']);
        $insert->registerAppendix('email', 'insert appendix');
        $update = $this->update($db, $state = new State(Node::MANAGED, ['city' => 'old']));
        $state->register('city', 'update');
        $update->registerAppendix('street', 'update appendix');
        $command = new MergeCommand($primary);
        $command->addCommand($insert);
        $command->addCommand($update);

        Assert::same(\iterator_to_array($command, false), [$primary]);
        Assert::same($primary->getStoreData(), [
            'name' => 'insert',
            'email' => 'insert appendix',
            'city' => 'update',
            'street' => 'update appendix',
        ]);
    }

    public function mergedValuesAreUncastedAndMapped(): void
    {
        $mapper = m::mock(MapperInterface::class);
        $mapper->shouldReceive('uncast')->andReturnUsing(
            static fn(array $data): array => \array_map(\json_encode(...), $data),
        );
        $mapper->shouldReceive('mapColumns')->andReturnUsing(
            static fn(array $data): array => \array_combine(
                \array_map(static fn(string $field): string => $field . '_column', \array_keys($data)),
                $data,
            ),
        );
        $db = $this->db();
        $primary = $this->insert($db);
        $state = new State(Node::MANAGED, ['tags' => []]);
        $state->register('tags', ['b']);
        $update = new Update($db, 'table', $state, $mapper, ['id']);
        $update->setScope('id', 1);
        $command = new MergeCommand($primary);
        $command->addCommand(new Insert($db, 'table', new State(Node::NEW, ['roles' => ['a']]), $mapper));
        $command->addCommand($update);

        \iterator_to_array($command, false);

        Assert::same($primary->getStoreData(), ['roles_column' => '["a"]', 'tags_column' => '["b"]']);
    }

    public function emptyKeysAndGeneratedFieldsAreNotMerged(): void
    {
        $db = $this->db();
        $primary = $this->insert($db);
        $state = new State(Node::NEW, ['id' => null, 'created' => null, 'updated' => null, 'name' => null]);
        $command = new MergeCommand($primary);
        $command->addCommand(new Insert($db, 'table', $state, null, ['id'], null, [
            'created' => GeneratedField::ON_INSERT,
            'updated' => GeneratedField::BEFORE_UPDATE,
        ]));

        \iterator_to_array($command, false);

        Assert::same($primary->getStoreData(), ['updated' => null, 'name' => null]);
    }

    private function database(): Database
    {
        $db = Memory::database();
        foreach (['user', 'profile'] as $table) {
            $schema = $db->table($table)->getSchema();
            $schema->primary('id');
            $schema->string('name')->nullable();
            $schema->string('email')->nullable();
            $schema->save();
        }

        return $db;
    }

    private function run(CommandInterface $command): Runner
    {
        $runner = Runner::innerTransaction();
        $runner->run($command);
        $runner->complete();

        return $runner;
    }

    private function rows(Database $db, string $table): array
    {
        return $db->select('name', 'email')->from($table)->orderBy('id')->fetchAll();
    }

    private function insertInto(DatabaseInterface $db, string $table, array $data): Insert
    {
        return new Insert($db, $table, new State(Node::SCHEDULED_INSERT, $data), null);
    }

    private function updateOf(DatabaseInterface $db, int $id, array $changes): Update
    {
        $state = new State(Node::MANAGED, []);
        $state->setData($changes);
        $update = new Update($db, 'user', $state, null, ['id']);
        $update->setScope('id', $id);

        return $update;
    }

    private function db(): DatabaseInterface
    {
        return m::mock(DatabaseInterface::class);
    }

    private function insert(DatabaseInterface $db, array $data = []): Insert
    {
        return new Insert($db, 'table', new State(Node::SCHEDULED_INSERT, $data), null);
    }

    private function update(DatabaseInterface $db, State $state): Update
    {
        $update = new Update($db, 'table', $state, null, ['id']);
        $update->setScope('id', 1);

        return $update;
    }
}
