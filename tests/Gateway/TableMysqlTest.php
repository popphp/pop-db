<?php

namespace Pop\Db\Test\Gateway;

use Pop\Db\Db;
use Pop\Db\Gateway;
use PHPUnit\Framework\TestCase;

class TableMysqlTest extends TestCase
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
        $table = new Gateway\Table('users');
        $this->assertInstanceOf('Pop\Db\Gateway\Table', $table);
        $this->assertEquals('users', $table->getTable());
        $this->db->disconnect();
    }

    public function testSetRows()
    {
        $table = new Gateway\Table('users');
        $table->setRows([
            ['username' => 'admin1'],
            ['username' => 'admin2']
        ]);
        $this->assertEquals(2, $table->getNumberOfRows());
        $this->assertEquals(2, $table->count());

        $this->db->disconnect();
    }

    public function testGetRows()
    {
        $table = new Gateway\Table('users');
        $this->assertTrue(is_array($table->getRows()));
        $this->assertTrue(is_array($table->rows()));
        $this->assertTrue(is_array($table->toArray()));
        $this->assertEquals(0, $table->getNumberOfRows());
        $this->assertEquals(0, $table->count());

        $i = 0;
        foreach ($table as $row) {
            $i++;
        }

        $this->assertEquals(0, $i);

        $this->db->disconnect();
    }

    public function testInsertAndSelect()
    {
        $table = new Gateway\Table('users');
        $this->assertFalse($table->hasRows());
        $table->insert([
            'username' => 'testuser1',
            'password' => 'password1',
            'email'    => 'testuser1@test.com'
        ]);

        $table->select(null, "username = testuser1");
        $this->assertTrue($table->hasRows());
        $this->assertEquals(1, $table->count());

        $table->insertRows([
            [
                'username' => 'testuser2',
                'password' => 'password2',
                'email'    => 'testuser2@test.com'
            ],
            [
                'username' => 'testuser3',
                'password' => 'password3',
                'email'    => 'testuser3@test.com'
            ]
        ]);

        $table->select();
        $this->assertTrue($table->hasRows());
        $this->assertEquals(3, $table->count());
        $this->db->disconnect();
    }

    public function testUpdate()
    {
        $table = new Gateway\Table('users');
        $table->insertRows([
            [
                'username' => 'testuser4',
                'password' => 'password4',
                'email'    => 'testuser4@test.com'
            ],
            [
                'username' => 'testuser5',
                'password' => 'password5',
                'email'    => 'testuser5@test.com'
            ],
            [
                'username' => 'testuser6',
                'password' => 'password6',
                'email'    => 'testuser6@test.com'
            ]
        ]);

        $table->update(['password' => '123456', 'email' => 'testuser123456@test.com'], "username = 'testuser6'");

        $table->select(null, "username = 'testuser6'");
        $rows = $table->getRows();
        $this->assertEquals('123456', $rows[0]['password']);
        $this->assertEquals('testuser123456@test.com', $rows[0]['email']);
        $this->db->disconnect();
    }

    public function testDelete()
    {
        $table = new Gateway\Table('users');
        $table->insert([
            'username' => 'testuser7',
            'password' => 'password7',
            'email'    => 'testuser7@test.com'
        ]);

        $table->delete("username = 'testuser7'");

        $table->select(null, "username = 'testuser7'");
        $this->assertFalse($table->hasRows());
        $this->db->disconnect();
    }

    public function testDeleteWithParameters()
    {
        $table = new Gateway\Table('users');
        $table->insert([
            'username' => 'testuser8',
            'password' => 'password8',
            'email'    => 'testuser8@test.com'
        ]);

        $table->delete("username = ?", ['username' => 'testuser8']);

        $table->select(null, "username = 'testuser8'");
        $this->assertFalse($table->hasRows());
        $this->db->disconnect();
    }

    public function testSelectWithParameters()
    {
        $table = new Gateway\Table('users');
        $table->insert([
            'username' => 'testuser9',
            'password' => 'password9',
            'email'    => 'testuser9@test.com'
        ]);

        $table->select(null, "username = ?", ['username' => 'testuser9'], ['offset' => 0, 'limit' => 1, 'order' => 'username ASC']);
        $this->assertTrue($table->hasRows());
        $rows = $table->getRows();
        $this->assertEquals('testuser9', $rows[0]['username']);
        $this->db->disconnect();
    }

    public function testSelectOrderArray()
    {
        $table = new Gateway\Table('users');
        $table->insert([
            'username' => 'testuser9',
            'password' => 'password9',
            'email'    => 'testuser9@test.com'
        ]);

        $table->select(null, "username = ?", ['username' => 'testuser9'], ['offset' => 0, 'limit' => 1, 'order' => ['username ASC']]);
        $this->assertTrue($table->hasRows());
        $rows = $table->getRows();
        $this->assertEquals('testuser9', $rows[0]['username']);
        $this->db->disconnect();
    }

    public function testSelectWithGroupOption()
    {
        $table = new Gateway\Table('users');
        $table->insert([
            'username' => 'testuser9',
            'password' => 'password9',
            'email'    => 'testuser9@test.com'
        ]);

        $table->select(['username'], null, [], ['group' => 'username']);
        $this->assertTrue($table->hasRows());
        $this->db->disconnect();
    }

    public function testGetTableInfo()
    {
        $table = new Gateway\Table('users');
        $tableInfo = $table->getTableInfo();
        $this->assertTrue(is_array($tableInfo));

        $schema = $this->db->createSchema();
        $schema->drop('users');
        $schema->execute();

        $this->db->disconnect();
    }

    public function testInsertRowsWithKeysInADifferentOrder()
    {
        $table = new Gateway\Table('users');
        $table->insertRows([
            ['username' => 'user1', 'password' => 'pass1', 'email' => 'user1@test.com'],
            ['email' => 'user2@test.com', 'password' => 'pass2', 'username' => 'user2'],
            ['password' => null, 'username' => 'user3', 'email' => 'user3@test.com']
        ]);

        $rows = $table->select(['username', 'password', 'email'], null, null, ['order' => 'username']);
        $this->assertEquals([
            ['username' => 'user1', 'password' => 'pass1', 'email' => 'user1@test.com'],
            ['username' => 'user2', 'password' => 'pass2', 'email' => 'user2@test.com'],
            ['username' => 'user3', 'password' => null, 'email' => 'user3@test.com']
        ], $rows);

        $schema = $this->db->createSchema();
        $schema->dropIfExists('users');
        $schema->execute();

        $this->db->disconnect();
    }

    public function testInsertRowsWithDifferentColumnsThrows()
    {
        $table  = new Gateway\Table('users');
        $first  = ['username' => 'user1', 'password' => 'pass1'];
        $others = [
            ['username' => 'user2'],
            ['username' => 'user2', 'password' => 'pass2', 'email' => 'user2@test.com'],
            ['username' => 'user2', 'email' => 'user2@test.com']
        ];

        foreach ($others as $other) {
            $message = null;
            try {
                $table->insertRows([$first, $other]);
            } catch (Gateway\Exception $e) {
                $message = $e->getMessage();
            }
            $this->assertSame('Error: The columns of row 2 do not match the columns of the first row.', $message);
        }

        // Nothing is inserted, not even the rows before it
        $this->assertEquals([], $table->select());

        $schema = $this->db->createSchema();
        $schema->dropIfExists('users');
        $schema->execute();

        $this->db->disconnect();
    }

}
