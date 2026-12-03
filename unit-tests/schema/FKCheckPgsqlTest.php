<?php

namespace Boctulus\Simplerest\tests;

require_once __DIR__ . '/../../app.php';

use PHPUnit\Framework\TestCase;
use Boctulus\Simplerest\Core\Libs\DB;
use Boctulus\Simplerest\Core\Libs\Schema;

class FKCheckPgsqlTest extends TestCase
{
    private ?string $previousConnection = null;

    protected function setUp(): void
    {
        $this->previousConnection = DB::getCurrentConnectionId();
    }

    protected function tearDown(): void
    {
        if ($this->previousConnection !== null) {
            DB::setConnection($this->previousConnection);
        }
    }

    /*
        Regression: Schema::FKcheck() used to call PDO::prepare(null) on
        pgsql because the driver had no case. PostgreSQL has no session-level
        foreign-key toggle, so disable/enable must be a no-op that never
        opens a connection.
    */
    public function test_foreign_key_check_is_noop_on_pgsql(): void
    {
        DB::setConnection('pg_test');

        $this->assertSame('pgsql', DB::driver());
        $this->assertNull(Schema::disableForeignKeyConstraints());
        $this->assertNull(Schema::enableForeignKeyConstraints());
    }
}
