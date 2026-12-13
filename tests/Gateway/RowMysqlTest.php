<?php

namespace Pop\Db\Test\Gateway;

use Pop\Db\Db;
use Pop\Db\Gateway;
use PHPUnit\Framework\TestCase;

class RowMysqlTest extends TestCase
{

    protected $db = null;

    public function setUp(): void
    {
        $this->db = Db::mysqlConnect([
            'database' => $_ENV['MYSQL_DB'],
            'username' => $_ENV['MYSQL_USER'],
            'password' => $_ENV['MYSQL_PASS'],
            'host'     => $_ENV['MYSQL_HOST']
        ]);

        $schema = $this->db->createSchema();

        $schema->dropIfExists('users');
        $schema->execute();

        $schema->create('users')
            ->int('id', 16)->increment()
            ->varchar('username', 255)
            ->varchar('password', 255)
            ->varchar('email', 255)
            ->primary('id');

        $schema->execute();

        \Pop\Db\Test\TestAsset\Users::setDb($this->db);
    }

    public function testConstructor()
    {
        $row = new Gateway\Row('users', ['id']);
        $row->setPrimaryValues([1]);
        $this->assertInstanceOf('Pop\Db\Gateway\Row', $row);
        $this->assertEquals(1, count($row->getPrimaryKeys()));
        $this->assertEquals(1, count($row->getPrimaryValues()));
        $this->assertTrue($row->doesPrimaryCountMatch());
        $this->db->disconnect();
    }

    public function testPrimaryMatchException()
    {
        $this->expectException('Pop\Db\Gateway\Exception');
        $row = new Gateway\Row('users', ['id']);
        $row->setPrimaryValues([1, 2]);
        $this->assertTrue($row->doesPrimaryCountMatch());
    }

    public function testSetAndGetColumns()
    {
        $row = new Gateway\Row('users', ['id']);
        $row->setColumns([
            'id'       => 1,
            'username' => 'testuser1',
            'password' => 'password1'
        ]);
        $columns        = $row->getColumns();
        $columnsToArray = $row->toArray();
        $this->assertTrue(($columns === $columnsToArray));
        $this->assertEquals(1, $columns['id']);
        $this->assertEquals('testuser1', $columns['username']);
        $this->assertEquals('password1', $columns['password']);
        $this->assertEquals(3, $row->count());

        $string = '';
        $i      = 0;
        foreach ($row as $column => $value) {
            $string .= $value;
            $i++;
        }

        $this->assertEquals('1testuser1password1', $string);
        $this->assertEquals(3, $i);
        $this->db->disconnect();
    }

    public function testGetDirty()
    {
        $row = new Gateway\Row('users', ['id']);
        $row->resetDirty();
        $row->username   = 'testuser1';
        $row['username'] = 'testuser2';
        $this->assertTrue($row->isDirty());
        $this->assertTrue(is_array($row->getDirty()));
        $dirty = $row->getDirty();
        // The original value is the one before the first change (none here)
        $this->assertNull($dirty['old']['username']);
        $this->assertEquals('testuser2', $dirty['new']['username']);
        $this->db->disconnect();
    }

    public function testSettersAndGetters()
    {
        $row = new Gateway\Row('users', ['id']);
        $row->username   = 'testuser1';
        $row['password'] = 'password1';
        $this->assertTrue(isset($row->username));
        $this->assertTrue(isset($row['password']));
        $this->assertEquals('testuser1', $row->username);
        $this->assertEquals('password1', $row['password']);
        unset($row->username);
        unset($row['password']);
        $this->assertFalse(isset($row->username));
        $this->assertFalse(isset($row['password']));
        $this->db->disconnect();
    }

    public function testFindException()
    {
        $this->expectException('Pop\Db\Gateway\Exception');
        $row = new Gateway\Row('users');
        $row->find(1);
    }

    public function testSaveAndFind()
    {
        $row = new Gateway\Row('users', ['id']);
        $row->save([
            'username' => 'testuser1',
            'password' => '123456'
        ]);
        $this->assertTrue(isset($row->id));
        $this->assertEquals(1, $row['id']);

        $newRow = new Gateway\Row('users', ['id']);
        $newRow->find(1);

        $this->assertTrue(isset($newRow->id));
        $this->assertEquals(1, $newRow->id);
        $this->assertTrue(isset($newRow->username));
        $this->assertEquals('testuser1', $newRow->username);
        $this->assertTrue(isset($newRow->password));
        $this->assertEquals('123456', $newRow->password);

        $newRow->find(1, ['username']);
        $this->assertFalse(isset($newRow->id));
        $this->assertTrue(isset($newRow->username));
        $this->assertEquals('testuser1', $newRow->username);
        $this->assertFalse(isset($newRow->password));

        $newRow->find(null);
        $this->assertFalse(isset($newRow->id));
        $this->db->disconnect();
    }

    public function testFindWithOffsetAndJoinOptions()
    {
        $schema = $this->db->createSchema();
        $schema->dropIfExists('user_meta');
        $schema->execute();
        $schema->create('user_meta')->int('user_id', 16)->varchar('note', 255);
        $schema->execute();

        $row = new Gateway\Row('users', ['id']);
        $row->save(['username' => 'testuser1', 'password' => '123456']);
        $row2 = new Gateway\Row('users', ['id']);
        $row2->save(['username' => 'testuser2', 'password' => '123456']);

        $this->db->query("INSERT INTO user_meta (user_id, note) VALUES (2, 'second user note')");

        // 'offset' skips the first matching row (there's only ever one per primary key
        // match here, so this exercises the branch without changing the result)
        $found = new Gateway\Row('users', ['id']);
        $found->find(2, [], ['offset' => 0]);
        $this->assertEquals('testuser2', $found->username);

        $joined = new Gateway\Row('users', ['id']);
        $joined->find(2, [], [
            'select' => ['users.*', 'user_meta.note'],
            'join'   => ['type' => 'leftJoin', 'table' => 'user_meta', 'columns' => ['users.id' => 'user_meta.user_id']]
        ]);
        $this->assertEquals('testuser2', $joined->username);
        $this->assertEquals('second user note', $joined->note);

        $joinedDefaultType = new Gateway\Row('users', ['id']);
        $joinedDefaultType->find(2, [], [
            'select' => ['users.*', 'user_meta.note'],
            'join'   => ['table' => 'user_meta', 'columns' => ['users.id' => 'user_meta.user_id']]
        ]);
        $this->assertEquals('second user note', $joinedDefaultType->note);

        $this->db->disconnect();
    }

    public function testUpdate()
    {
        $row = new Gateway\Row('users', ['id']);
        $row->save([
            'username' => 'testuser1',
            'password' => '123456'
        ]);
        $this->assertTrue(isset($row->id));
        $this->assertEquals(1, $row['id']);

        $row = new Gateway\Row('users', ['id']);
        $row->find(1);

        $this->assertTrue(isset($row->id));
        $this->assertEquals(1, $row->id);
        $this->assertTrue(isset($row->username));
        $this->assertEquals('testuser1', $row->username);
        $this->assertTrue(isset($row->password));
        $this->assertEquals('123456', $row->password);

        $row->username = 'testuser2';
        $row->password = '987654';
        $row->update();

        $newRow = new Gateway\Row('users', ['id']);
        $newRow->find(1);

        $this->assertTrue(isset($newRow->id));
        $this->assertEquals(1, $newRow->id);
        $this->assertTrue(isset($newRow->username));
        $this->assertEquals('testuser2', $newRow->username);
        $this->assertTrue(isset($newRow->password));
        $this->assertEquals('987654', $newRow->password);
        $this->db->disconnect();
    }

    public function testDeleteException()
    {
        $this->expectException('Pop\Db\Gateway\Exception');
        $row = new Gateway\Row('users');
        $row->delete();
        $this->db->disconnect();
    }

    public function testDelete()
    {
        $row = new Gateway\Row('users', ['id']);
        $row->save([
            'username' => 'testuser1',
            'password' => '123456'
        ]);
        $this->assertTrue(isset($row->id));
        $this->assertEquals(1, $row['id']);

        $row = new Gateway\Row('users', ['id']);
        $row->find(1);

        $this->assertTrue(isset($row->id));
        $this->assertEquals(1, $row->id);
        $this->assertTrue(isset($row->username));
        $this->assertEquals('testuser1', $row->username);
        $this->assertTrue(isset($row->password));
        $this->assertEquals('123456', $row->password);

        $row->delete();

        $newRow = new Gateway\Row('users', ['id']);
        $newRow->find(1);

        $this->assertFalse(isset($newRow->id));

        $newRow2 = new Gateway\Row('users', ['id']);
        $newRow2->id = null;
        $newRow2->setPrimaryValues([null]);
        $newRow2->delete();
        $this->assertFalse(isset($newRow2->id));

        $schema = $this->db->createSchema();
        $schema->dropIfExists('users');
        $schema->execute();

        $this->db->disconnect();
    }

    /**
     * UPDATE statements the profiler saw
     */
    protected function updateQueries(\Pop\Db\Adapter\Profiler\Profiler $profiler): array
    {
        $queries = [];
        foreach ($profiler->getSteps() as $step) {
            if (str_starts_with((string)$step->getQuery(), 'UPDATE')) {
                $queries[] = (string)$step->getQuery();
            }
        }
        return $queries;
    }

    public function testUpdateWithOnlyThePrimaryKeyChangedRunsNoQuery()
    {
        $this->db->query("INSERT INTO `users` (`username`) VALUES ('testuser1')");
        $profiler = new \Pop\Db\Adapter\Profiler\Profiler();
        $this->db->setProfiler($profiler);

        foreach ([null, 5] as $id) {
            $row = new Gateway\Row('users', ['id']);
            $row->find(1);
            $row->id = $id;
            $this->assertSame($row, $row->update());
        }
        $this->assertSame([], $this->updateQueries($profiler));

        // A change to another column still updates it, by the original key
        $row = new Gateway\Row('users', ['id']);
        $row->find(1);
        $row->id       = null;
        $row->username = 'testuser2';
        $row->update();
        $this->assertSame(['UPDATE `users` SET `username` = ? WHERE (`id` = ?)'], $this->updateQueries($profiler));

        $this->db->query('SELECT * FROM `users`');
        $rows = $this->db->fetchAll();
        $this->assertCount(1, $rows);
        $this->assertEquals(1, $rows[0]['id']);
        $this->assertEquals('testuser2', $rows[0]['username']);

        $schema = $this->db->createSchema();
        $schema->dropIfExists('users');
        $schema->execute();

        $this->db->disconnect();
    }

    public function testUpdateOnATableOfOnlyPrimaryKeysRunsNoQuery()
    {
        $this->db->query('DROP TABLE IF EXISTS `row_links`');
        $this->db->query('CREATE TABLE `row_links` (`a` INT, `b` INT, PRIMARY KEY (`a`, `b`))');
        $this->db->query('INSERT INTO `row_links` VALUES (1, 2)');
        Db::setDb($this->db, null, 'row_links');
        $profiler = new \Pop\Db\Adapter\Profiler\Profiler();
        $this->db->setProfiler($profiler);

        $row = new Gateway\Row('row_links', ['a', 'b']);
        $row->find([1, 2]);
        $this->assertSame($row, $row->update());
        $this->assertSame([], $this->updateQueries($profiler));

        $this->db->query('DROP TABLE IF EXISTS `row_links`');
        $schema = $this->db->createSchema();
        $schema->dropIfExists('users');
        $schema->execute();

        $this->db->disconnect();
    }

}
