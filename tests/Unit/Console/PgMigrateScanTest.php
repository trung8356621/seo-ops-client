<?php

declare(strict_types=1);

namespace Tests\Unit\Console;

use App\Console\Commands\PgMigrateCommand;
use PHPUnit\Framework\TestCase;

final class PgMigrateScanTest extends TestCase
{
    public function test_postgres_grammar_output_is_clean(): void
    {
        $sql = 'create table "client_transfer_ledger" ("id" bigserial not null primary key, "target_id" bigint null, "created_at" timestamp(0) without time zone null)'
            ."\n".'alter table "client_transfer_ledger" add constraint "x_unique" unique ("run_id", "source_ref")'
            ."\n".'select exists (select 1 from pg_class c where c.relname = \'x\')';

        self::assertSame([], (new PgMigrateCommand)->scan($sql));
    }

    public function test_mysql_only_raw_statements_are_flagged(): void
    {
        $cmd = new PgMigrateCommand;
        foreach ([
            'alter table `keywords` add `x` int' => 'backtick',
            'create table t (id int) ENGINE=InnoDB' => 'ENGINE=',
            'alter table t modify column phrase varchar(191)' => 'MODIFY',
            'alter table t add fulltext index ft (body)' => 'FULLTEXT',
            'update t set c = IFNULL(c, 0)' => 'MySQL function',
            'alter table t convert to character set utf8mb4' => 'utf8mb4',
            'insert ignore into t values (1)' => 'INSERT IGNORE',
            'alter table t add c int unsigned' => 'UNSIGNED',
        ] as $sql => $label) {
            $found = $cmd->scan($sql);
            self::assertNotSame([], $found, $sql);
            self::assertStringContainsString($label, implode(' ', $found), $sql);
        }
    }
}
