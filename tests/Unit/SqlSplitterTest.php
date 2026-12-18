<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Infrastructure\Database\SqlSplitter;
use PHPUnit\Framework\TestCase;

final class SqlSplitterTest extends TestCase
{
    public function testSplitsSimpleStatements(): void
    {
        self::assertSame(
            ['SELECT 1', 'SELECT 2'],
            SqlSplitter::split("SELECT 1;\nSELECT 2;"),
        );
    }

    public function testKeepsSemicolonInsideString(): void
    {
        self::assertSame(
            ["INSERT INTO t VALUES ('a;b')", 'SELECT 1'],
            SqlSplitter::split("INSERT INTO t VALUES ('a;b'); SELECT 1;"),
        );
    }

    public function testHandlesEscapedQuote(): void
    {
        self::assertSame(
            ["SELECT 'it\\'s; fine'"],
            SqlSplitter::split("SELECT 'it\\'s; fine';"),
        );
    }

    public function testIgnoresLineComments(): void
    {
        self::assertSame(
            ['SELECT 1'],
            SqlSplitter::split("-- a comment; with semicolon\nSELECT 1;\n# another; comment"),
        );
    }

    public function testIgnoresBlockComments(): void
    {
        self::assertSame(
            ['SELECT 1'],
            SqlSplitter::split('/* block; comment */ SELECT 1;'),
        );
    }

    public function testBacktickIdentifiers(): void
    {
        self::assertSame(
            ['SELECT `weird;name` FROM t'],
            SqlSplitter::split('SELECT `weird;name` FROM t;'),
        );
    }

    public function testTrailingStatementWithoutSemicolon(): void
    {
        self::assertSame(['SELECT 1', 'SELECT 2'], SqlSplitter::split('SELECT 1; SELECT 2'));
    }

    public function testEmptyAndCommentOnlyInput(): void
    {
        self::assertSame([], SqlSplitter::split(''));
        self::assertSame([], SqlSplitter::split("-- nothing here;\n"));
    }

    public function testStatementSeparatorInsideDoubleQuotedString(): void
    {
        self::assertSame(
            ['SELECT "a;b"'],
            SqlSplitter::split('SELECT "a;b";'),
        );
    }
}
