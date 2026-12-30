<?php

namespace Tests\Unit\Database;

use App\Support\MySqlDump;
use PHPUnit\Framework\TestCase;

/**
 * The pieces of the MySQL dump that do not need a database server.
 *
 * The escaping is the part that matters most: a value written into the dump
 * has to come back out of MySQL unchanged, so the quote, the backslash, the
 * newline, the carriage return, the NUL byte and Ctrl-Z all have to be
 * escaped. A newline that is not escaped ends the statement.
 */
class MySqlDumpTest extends TestCase
{
    public function test_a_string_is_escaped_the_way_mysql_expects(): void
    {
        $this->assertSame("'O\\'Brien'", MySqlDump::value("O'Brien"));
        $this->assertSame("'back\\\\slash'", MySqlDump::value('back\\slash'));
        $this->assertSame("'line one\\nline two'", MySqlDump::value("line one\nline two"));
        $this->assertSame("'carriage\\rreturn'", MySqlDump::value("carriage\rreturn"));
        $this->assertSame("'nul\\0byte'", MySqlDump::value("nul\0byte"));
        $this->assertSame("'ctrl\\Zend'", MySqlDump::value("ctrl\x1aend"));
        $this->assertSame("'quote \\\" and \\' both'", MySqlDump::value("quote \" and ' both"));
    }

    public function test_null_and_numbers_are_written_unquoted(): void
    {
        $this->assertSame('NULL', MySqlDump::value(null));
        $this->assertSame('42', MySqlDump::value(42));
        $this->assertSame('1.5', MySqlDump::value(1.5));
        $this->assertSame('1', MySqlDump::value(true));
        $this->assertSame('0', MySqlDump::value(false));

        // A numeric column is written bare; any other column is quoted.
        $this->assertSame('42.50', MySqlDump::value('42.50', true));
        $this->assertSame("'42.50'", MySqlDump::value('42.50', false));
        $this->assertSame("'not-a-number'", MySqlDump::value('not-a-number', true));
    }

    public function test_unicode_stays_as_it_is(): void
    {
        $value = 'unicode 😀 قرباب';

        $this->assertSame("'" . $value . "'", MySqlDump::value($value));
    }

    public function test_an_identifier_is_quoted_with_backticks(): void
    {
        $this->assertSame('`users`', MySqlDump::quoteIdentifier('users'));
        $this->assertSame('`we``ird`', MySqlDump::quoteIdentifier('we`ird'));
    }
}
