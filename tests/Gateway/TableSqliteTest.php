<?php

namespace Pop\Db\Test\Gateway;

use Pop\Db\Db;
use Pop\Db\Gateway;
use PHPUnit\Framework\TestCase;

class TableSqliteTest extends TestCase
{

    protected $db = null;

    public function setUp(): void
    {
        chmod(__DIR__ . '/../tmp', 0777);
        touch(__DIR__ . '/../tmp/db.sqlite');
        chmod(__DIR__ . '/../tmp/db.sqlite', 0777);

        $this->db = Db::sqliteConnect([
            'database' => __DIR__ . '/../tmp/db.sqlite'
        ]);

        $schema = $this->db->createSchema();

        $schema->dropIfExists('sq_users');
        $schema->execute();

        $schema->create('sq_users')
            ->int('id', 16)->increment()
            ->varchar('username', 255)
            ->varchar('password', 255)
            ->varchar('email', 255)
            ->primary('id');

        $schema->execute();

        \Pop\Db\Test\TestAsset\SqUsers::setDb($this->db);
    }

    public function testInsert()
    {
        $table = new Gateway\Table('sq_users');
        $this->assertFalse($table->hasRows());
        $table->insert([
            'username' => 'testuser1',
            'password' => 'password1',
            'email'    => 'testuser1@test.com'
        ]);

        $table->select(null, "username = testuser1");
        $this->assertTrue($table->hasRows());
        $this->assertEquals(1, $table->count());
        $this->db->disconnect();
    }

    public function testInsertRows()
    {
        $table = new Gateway\Table('sq_users');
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

        $table->select(null, "username = testuser2");
        $this->assertTrue($table->hasRows());
        $this->assertEquals(1, $table->count());
        $this->db->disconnect();
    }

    public function testUpdate()
    {
        $table = new Gateway\Table('sq_users');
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
    }

    public function testSelectWithOrderAndNoDirection()
    {
        $table = new Gateway\Table('sq_users');
        $table->insertRows([
            [
                'username' => 'ccc',
                'password' => 'password7',
                'email'    => 'ccc@test.com'
            ],
            [
                'username' => 'aaa',
                'password' => 'password8',
                'email'    => 'aaa@test.com'
            ],
            [
                'username' => 'bbb',
                'password' => 'password9',
                'email'    => 'bbb@test.com'
            ]
        ]);

        // A bare column with no direction must default to ASC, not fall through as
        // a null direction into the adapter's escape() (a TypeError on SQLite)
        $rows = $table->select(null, null, null, ['order' => 'username']);
        $this->assertEquals(['aaa', 'bbb', 'ccc'], array_column($rows, 'username'));

        $rows = $table->select(null, null, null, ['order' => 'username ASC']);
        $this->assertEquals(['aaa', 'bbb', 'ccc'], array_column($rows, 'username'));

        $rows = $table->select(null, null, null, ['order' => 'username DESC']);
        $this->assertEquals(['ccc', 'bbb', 'aaa'], array_column($rows, 'username'));
    }

    public function testSelectWithDescendingOrderPrefix()
    {
        $table = new Gateway\Table('sq_users');
        $table->insertRows([
            [
                'username' => 'ccc',
                'password' => 'password7',
                'email'    => 'ccc@test.com'
            ],
            [
                'username' => 'aaa',
                'password' => 'password8',
                'email'    => 'aaa@test.com'
            ],
            [
                'username' => 'bbb',
                'password' => 'password9',
                'email'    => 'bbb@test.com'
            ]
        ]);

        $rows = $table->select(null, null, null, ['order' => '-username']);
        $this->assertEquals(['ccc', 'bbb', 'aaa'], array_column($rows, 'username'));
    }

    public function testSelectOrderedAndGroupedByFunctionWithCommas()
    {
        $table = new Gateway\Table('sq_users');
        $table->insertRows([
            ['username' => 'ccc', 'password' => 'password7', 'email' => 'ccc@test.com'],
            ['username' => 'aaa', 'password' => 'password8', 'email' => 'aaa@test.com'],
            ['username' => 'bbb', 'password' => 'password9', 'email' => 'bbb@test.com']
        ]);

        foreach (['COALESCE(username, email)', ['COALESCE(username, email)'], 'COALESCE(username, email) ASC, id DESC'] as $order) {
            $rows = $table->select(null, null, null, ['order' => $order]);
            $this->assertEquals(['aaa', 'bbb', 'ccc'], array_column($rows, 'username'));
        }

        foreach (['COALESCE(username, email) DESC', '-COALESCE(username, email)', ['COALESCE(username, email) DESC', 'id']] as $order) {
            $rows = $table->select(null, null, null, ['order' => $order]);
            $this->assertEquals(['ccc', 'bbb', 'aaa'], array_column($rows, 'username'));
        }

        $rows = $table->select(['username'], null, null, ['group' => 'COALESCE(username, email)', 'order' => 'username']);
        $this->assertEquals(['aaa', 'bbb', 'ccc'], array_column($rows, 'username'));
    }

    public function testSelectWithUnrecognisedOptionKeyTriggersNotice()
    {
        $table = new Gateway\Table('sq_users');
        $table->insertRows([
            [
                'username' => 'ccc',
                'password' => 'password7',
                'email'    => 'ccc@test.com'
            ],
            [
                'username' => 'aaa',
                'password' => 'password8',
                'email'    => 'aaa@test.com'
            ],
            [
                'username' => 'bbb',
                'password' => 'password9',
                'email'    => 'bbb@test.com'
            ]
        ]);

        $notices = [];
        set_error_handler(function ($errno, $errstr) use (&$notices) {
            if ($errno === E_USER_NOTICE) {
                $notices[] = $errstr;
            }
            return true;
        });

        try {
            // A misspelled key is still ignored - it just no longer happens silently
            $rows = $table->select(null, null, null, ['limitt' => 2]);
            $this->assertCount(3, $rows);

            // The lookup is case-sensitive, so a wrong-cased key is unrecognised too
            $table->select(null, null, null, ['Limit' => 2]);
            $table->select(null, null, null, ['orderBy' => 'username DESC']);

            // ...and a recognised key must stay silent
            $rows = $table->select(null, null, null, ['limit' => 2]);
            $this->assertCount(2, $rows);
        } finally {
            restore_error_handler();
        }

        $this->assertCount(3, $notices);
        $this->assertStringContainsString('limitt', $notices[0]);
        $this->assertStringContainsString('Limit', $notices[1]);
        $this->assertStringContainsString('orderBy', $notices[2]);
    }

    public function testGetTableInfo()
    {
        $table = new Gateway\Table('sq_users');
        $tableInfo = $table->getTableInfo();
        $this->assertTrue(is_array($tableInfo));

        $schema = $this->db->createSchema();
        $schema->drop('sq_users');
        $schema->execute();

        $this->db->disconnect();
        unlink(__DIR__ . '/../tmp/db.sqlite');
    }

    public function testInsertRowsWithKeysInADifferentOrder()
    {
        $table = new Gateway\Table('sq_users');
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
        $schema->dropIfExists('sq_users');
        $schema->execute();

        $this->db->disconnect();
    }

    public function testInsertRowsWithDifferentColumnsThrows()
    {
        $table  = new Gateway\Table('sq_users');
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
        $schema->dropIfExists('sq_users');
        $schema->execute();

        $this->db->disconnect();
    }

}
