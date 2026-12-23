<?php

namespace Boctulus\Simplerest\tests;

require_once __DIR__ . '/../../app.php';

use PHPUnit\Framework\TestCase;
use Boctulus\Simplerest\Core\Libs\DB;

/**
 * Grupos (group()/and()/or()/not()) en sentencias de escritura.
 *
 * group() registra el predicado con la conjunción embebida ("AND (...)") en
 * $this->where y where_group_op[ix] = ''. whereFormedQuery() lo tolera, pero
 * UPDATE/DELETE armaban su WHERE con implode(' AND ', where) y producian
 * "... AND AND (...)" — error de sintaxis en prepare() (MySQL y PGSQL).
 *
 * Los casos de escritura usan dontExec(): se llega a prepare() (donde aparece
 * el error de sintaxis) pero nunca se ejecuta, asi que ninguna fila es tocada.
 *
 * Ejecutar con: ./vendor/bin/phpunit unit-tests/query-builder/GroupPredicateWriteTest.php
 */
class GroupPredicateWriteTest extends TestCase
{
    public function setUp(): void
    {
        DB::setConnection('main');
    }

    protected function table()
    {
        return DB::table('products');
    }

    function test_update_with_and_group_has_single_conjunction()
    {
        $q = $this->table()
            ->dontExec()
            ->where(['id' => '__non_existent_id__'])
            ->group(function ($m): void {
                $m->where(['belongs_to' => 1]);
            });

        $q->update(['cost' => 1]);

        $sql = $q->getLastPrecompiledQuery();

        $this->assertStringNotContainsString('AND AND', $sql);
        $this->assertMatchesRegularExpression('/\(\s*`?belongs_to`?\s*=\s*\?\s*\)/', $sql);
    }

    function test_hard_delete_with_and_group_has_single_conjunction()
    {
        $this->table()
            ->dontExec()
            ->where(['id' => '__non_existent_id__'])
            ->group(function ($m): void {
                $m->where(['belongs_to' => 1]);
            })
            ->delete(false);

        $sql = DB::getLog();

        $this->assertStringNotContainsString('AND AND', $sql);
        $this->assertMatchesRegularExpression('/\(\s*`?belongs_to`?\s*=\s*1\s*\)/', $sql);
    }

    function test_soft_delete_with_and_group_has_single_conjunction()
    {
        $q = $this->table()
            ->dontExec()
            ->where(['id' => '__non_existent_id__'])
            ->group(function ($m): void {
                $m->where(['belongs_to' => 1]);
            });

        $q->delete(true);

        $sql = $q->getLastPrecompiledQuery();

        $this->assertStringNotContainsString('AND AND', $sql);
        $this->assertMatchesRegularExpression('/\(\s*`?belongs_to`?\s*=\s*\?\s*\)/', $sql);
    }

    function test_update_with_or_group_preserves_or_conjunction()
    {
        $q = $this->table()
            ->dontExec()
            ->where(['id' => '__non_existent_id__'])
            ->or(function ($m): void {
                $m->where(['belongs_to' => 1]);
            });

        $q->update(['cost' => 1]);

        $sql = $q->getLastPrecompiledQuery();

        $this->assertStringNotContainsString('AND AND', $sql);
        $this->assertStringNotContainsString('AND OR', $sql);
        $this->assertMatchesRegularExpression('/\bOR\s*\(\s*`?belongs_to`?\s*=\s*\?\s*\)/i', $sql);
    }

    function test_update_with_not_group_preserves_negation()
    {
        $q = $this->table()
            ->dontExec()
            ->where(['id' => '__non_existent_id__'])
            ->not(function ($m): void {
                $m->where(['belongs_to' => 1]);
            });

        $q->update(['cost' => 1]);

        $sql = $q->getLastPrecompiledQuery();

        $this->assertStringNotContainsString('AND AND', $sql);
        $this->assertMatchesRegularExpression('/NOT\s*\(\s*`?belongs_to`?\s*=\s*\?\s*\)/i', $sql);
    }

    function test_group_with_multiple_inner_conditions_stays_grouped()
    {
        $q = $this->table()
            ->dontExec()
            ->where(['id' => '__non_existent_id__'])
            ->group(function ($m): void {
                $m->where(['belongs_to' => 1])
                    ->where(['cost' => 2]);
            });

        $q->update(['cost' => 1]);

        $sql = $q->getLastPrecompiledQuery();

        $this->assertStringNotContainsString('AND AND', $sql);
        $this->assertMatchesRegularExpression(
            '/\(\s*`?belongs_to`?\s*=\s*\?\s+AND\s+`?cost`?\s*=\s*\?\s*\)/i',
            $sql
        );
    }

    function test_select_with_group_first_condition_has_no_leading_conjunction()
    {
        // group() como primera condicion: el elemento where[0] no debe empezar
        // con "AND", o el WHERE queda "WHERE AND (...)" en cualquier operacion.
        $q = $this->table()
            ->dontExec()
            ->group(function ($m): void {
                $m->where(['belongs_to' => 1]);
            })
            ->where(['id' => '__non_existent_id__']);

        $q->get();

        $sql = DB::getLog();

        $this->assertDoesNotMatchRegularExpression('/WHERE\s+AND\b/i', $sql);
        $this->assertMatchesRegularExpression('/\(\s*`?belongs_to`?\s*=\s*1\s*\)/', $sql);
    }

    function test_update_with_group_first_condition_has_no_leading_conjunction()
    {
        $q = $this->table()
            ->dontExec()
            ->group(function ($m): void {
                $m->where(['belongs_to' => 1]);
            })
            ->where(['id' => '__non_existent_id__']);

        $q->update(['cost' => 1]);

        $sql = $q->getLastPrecompiledQuery();

        $this->assertDoesNotMatchRegularExpression('/WHERE\s+AND\b/i', $sql);
        $this->assertStringNotContainsString('AND AND', $sql);
    }

    function test_select_group_regression_keeps_parenthesized_predicate()
    {
        $this->table()
            ->dontExec()
            ->where(['id' => '__non_existent_id__'])
            ->group(function ($m): void {
                $m->where(['belongs_to' => 1]);
            })
            ->get();

        $sql = DB::getLog();

        $this->assertStringNotContainsString('AND AND', $sql);
        $this->assertMatchesRegularExpression('/id`?\s*=.*AND\s*\(\s*`?belongs_to`?\s*=/i', $sql);
    }
}
