<?php

declare(strict_types=1);

namespace G\Dotenv\Tests;

use PHPUnit\Framework\TestCase;
use G\Dotenv\{Dotenv};
use RuntimeException;

final class DotenvTest extends TestCase
{
    protected string $envFile = __DIR__ . '/.env.test';

    public function testLoad()
    {
        $dotenv = new Dotenv();
        $dotenv = $dotenv->load('tests/.env', 'tests/.env.${APP_ENV}');

        $this->assertTrue($dotenv->has('KEY_TEST'));
        $this->assertTrue($dotenv->has('KEY_WITH_SPACES'));
        $this->assertFalse($dotenv->has('KEY_DOES_NOT_EXIST'));
        $this->assertFalse($dotenv->has('export KEY_EXPORTED'));

        $this->assertSame('VALUE', $dotenv->get('KEY_TEST'));
        $this->assertSame('VALUE WITH SPACES', $dotenv->get('KEY_WITH_SPACES'));
        $this->assertSame('default', $dotenv->get('KEY_DOES_NOT_EXIST', 'default'));

        $this->assertSame('value', $dotenv->get('key_with_quotes'));
        $this->assertSame('value', $dotenv->get('key_with_double_quotes'));
        $this->assertSame('value=with=equals=sign', $dotenv->get('key_with_equals_sign'));
        $this->assertSame('value#with#hash', $dotenv->get('key_with_hash'));
        $this->assertSame('value', $dotenv->get('key_with_comment'));
        $this->assertSame('value', $dotenv->get('key_with_quotes_and_comment'));
        $this->assertSame("value\non\n3 lines", $dotenv->get('key_on_3_lines'));
        $this->assertSame('', $dotenv->get('key_without_value', 'default'));
        $this->assertSame('', $dotenv->get('key_empty_value', 'default'));
        $this->assertSame('value', $dotenv->get('KEY_EXPORTED'));
    }

    // public function testLoadFromData()
    // {
    //     $dotenv = (new Dotenv())->loadFromData([
    //         'FOO' => 'BAR',
    //         'BAR' => 'BAZ',
    //     ]);

    //     $this->assertTrue($dotenv->has('FOO'));
    //     $this->assertTrue($dotenv->has('BAR'));
    //     $this->assertFalse($dotenv->has('BAZ'));

    //     $this->assertSame('BAR', $dotenv->get('FOO'));
    //     $this->assertSame('BAZ', $dotenv->get('BAR'));
    //     $this->assertSame('Value does not exist', $dotenv->get('BAZ', 'Value does not exist'));
    // }

    // public function testLoadFromEnv()
    // {
    //     $dotenv = (new Dotenv())->loadFromEnv();

    //     $this->assertTrue($dotenv->has('FOO'));
    //     $this->assertTrue($dotenv->has('BAR'));
    //     $this->assertFalse($dotenv->has('BAZ'));

    //     $this->assertSame('BAR', $dotenv->get('FOO'));
    //     $this->assertSame('BAZ', $dotenv->get('BAR'));
    //     $this->assertSame('', $dotenv->get('BAZ'));
    // }

    public function testLoadWithInvalidPath()
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('File not found: ' . __DIR__ . '/.env.invalid');
        $dotenv = new Dotenv([Dotenv::OPT_STRICT_FILES => true]);
        $dotenv = $dotenv->load(__DIR__ . '/.env.invalid');
    }

    // public function testLoadWithUnreadableFile()
    // {
    //     if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
    //         $this->markTestSkipped('This test cannot run on Windows.');
    //     }

    //     $this->markTestIncomplete('Need to find a way to test this');
    //     // touch(__DIR__ . '/.env.unreadable');
    //     // $this->handle = fopen(__DIR__ . '/.env.unreadable', 'w');
    //     // flock($this->handle, LOCK_EX);
    //     // fwrite($this->handle, 'FOO=BAR');
    //     // chmod(__DIR__ . '/.env.unreadable', 0o000);

    //     // $this->assertIsNotReadable(__DIR__ . '/.env.unreadable', 'File should not be readable');
    //     // $this->expectException(RuntimeException::class);
    //     // $this->expectExceptionMessage('File not readable: ' . __DIR__ . '/.env.unreadable');
    //     // (new Dotenv())->load(__DIR__ . '/.env.unreadable');
    // }

    public function testStore()
    {
        $dotenv = new Dotenv([Dotenv::OPT_UNSAFE => true]);
        $dotenv = $dotenv->load($this->envFile);

        $dotenv->store();

        $this->assertSame('VALUE', getenv('KEY_TEST'));
        $this->assertSame('VALUE', $_ENV['KEY_TEST']);
    }

    public function testGetValues()
    {
        $dotenv = new Dotenv();
        $dotenv = $dotenv->load($this->envFile);

        $this->assertContains('value', $dotenv->getValues());
    }

    public function testWithValue()
    {
        $dotenv = new Dotenv();
        $dotenv = $dotenv->load($this->envFile);

        $dotenv = $dotenv->withValue('BAZ', 'FOO');

        $this->assertTrue($dotenv->has('KEY_TEST'));
        $this->assertTrue($dotenv->has('BAZ'));

        $this->assertSame('VALUE', $dotenv->get('KEY_TEST'));
        $this->assertSame('FOO', $dotenv->get('BAZ'));
    }

    public function testWithoutValue()
    {
        $dotenv = new Dotenv([Dotenv::OPT_UNSAFE => true]);
        $dotenv = $dotenv->load($this->envFile);

        $this->assertTrue($dotenv->has('KEY_WITH_SPACES'));

        $dotenv = $dotenv->withoutValue('KEY_WITH_SPACES');

        // for code coverage
        $dotenv->store();

        $this->assertTrue($dotenv->has('KEY_TEST'));
        $this->assertFalse($dotenv->has('KEY_WITH_SPACES'));

        $this->assertSame('VALUE', $dotenv->get('KEY_TEST'));
        $this->assertSame('default', $dotenv->get('KEY_WITH_SPACES', 'default'));
    }

    public function testInvalidKey()
    {
        $this->expectException(RuntimeException::class);

        (new Dotenv())->withValue('INVALID KEY', 'VALUE');
    }

    protected function tearDown(): void
    {
        foreach (['KEY_TEST', 'KEY_WITH_SPACES', 'DOTENV_T_A', 'DOTENV_T_ZERO'] as $key) {
            unset($_ENV[$key]);
            putenv($key);
        }
    }

    // -------------------------------------------------------------------------
    // Syntax
    // -------------------------------------------------------------------------

    public function testHashInsideAnUnquotedValueIsNotAComment(): void
    {
        $dotenv = (new Dotenv())->load("PASSWORD=abc#123\nCOLOR=#fff\nNAME=value # comment\nQUOTED='value'# comment");

        $this->assertSame('abc#123', $dotenv->get('PASSWORD'));
        $this->assertSame('', $dotenv->get('COLOR', 'default'));
        $this->assertSame('value', $dotenv->get('NAME'));
        $this->assertSame('value', $dotenv->get('QUOTED'));
    }

    public function testWindowsLineEndings(): void
    {
        $dotenv = (new Dotenv())->load("A=\"quoted\"\r\nB=plain\r\nC='x' # comment\r\nD=\"\"\"\r\nl1\r\nl2\r\n\"\"\"\r\n");

        $this->assertSame(['A' => 'quoted', 'B' => 'plain', 'C' => 'x', 'D' => "l1\nl2"], $dotenv->getValues());
    }

    public function testExportKeywordNeedsASpace(): void
    {
        $dotenv = (new Dotenv())->load("export A=1\nexportB=2");

        $this->assertSame(['A' => '1', 'exportB' => '2'], $dotenv->getValues());
    }

    public function testQuotedValueKeepsItsSpaces(): void
    {
        $dotenv = (new Dotenv())->load("DOTENV_T_A=\"  padded  \"");
        $dotenv->store();

        $this->assertSame('  padded  ', $dotenv->get('DOTENV_T_A'));
        $this->assertSame('  padded  ', $_ENV['DOTENV_T_A']);
    }

    public function testLastDefinitionWins(): void
    {
        $this->assertSame('2', (new Dotenv())->load('A=1', 'A=2')->get('A'));
    }

    // -------------------------------------------------------------------------
    // Interpolation
    // -------------------------------------------------------------------------

    public function testInterpolationUsesLoadedValues(): void
    {
        $dotenv = (new Dotenv())->load('NAME=world', 'GREETING=hello ${NAME}', 'OTHER=${UNKNOWN_DOTENV_KEY}');

        $this->assertSame('hello world', $dotenv->get('GREETING'));
        $this->assertSame('${UNKNOWN_DOTENV_KEY}', $dotenv->get('OTHER'));
    }

    public function testInterpolationAcceptsTheValueZero(): void
    {
        putenv('DOTENV_T_ZERO=0');

        $this->assertSame('0', (new Dotenv())->load('A=${DOTENV_T_ZERO}')->get('A'));
    }

    // -------------------------------------------------------------------------
    // Files
    // -------------------------------------------------------------------------

    public function testMissingFileIsSkippedByDefault(): void
    {
        $dotenv = (new Dotenv())->load(__DIR__ . '/.env.invalid', __DIR__ . '/.env');

        $this->assertSame('test', $dotenv->get('APP_ENV'));
    }

    public function testGlobPattern(): void
    {
        $dotenv = (new Dotenv())->load(__DIR__ . '/.env.t*');

        $this->assertSame('VALUE', $dotenv->get('KEY_TEST'));
    }

    public function testWithoutCascadeOnlyTheFirstFileIsLoaded(): void
    {
        $dotenv = (new Dotenv([Dotenv::OPT_CASCADE_FILES => false]))->load(
            __DIR__ . '/.env.invalid',
            __DIR__ . '/.env',
            $this->envFile
        );

        $this->assertTrue($dotenv->has('APP_ENV'));
        $this->assertFalse($dotenv->has('KEY_TEST'));
    }

    public function testWithoutCascadeAGlobCountsAsTheFirstFile(): void
    {
        $dotenv = (new Dotenv([Dotenv::OPT_CASCADE_FILES => false]))->load(__DIR__ . '/.env.t*', __DIR__ . '/.env');

        $this->assertTrue($dotenv->has('KEY_TEST'));
        $this->assertFalse($dotenv->has('APP_ENV'));
    }

    // -------------------------------------------------------------------------
    // Immutability and storage
    // -------------------------------------------------------------------------

    public function testLoadAndMutationsLeaveTheOriginalUntouched(): void
    {
        $empty = new Dotenv();
        $loaded = $empty->load('A=1');
        $extended = $loaded->withValue('B', '2');
        $reduced = $loaded->withoutValue('A');

        $this->assertSame([], $empty->getValues());
        $this->assertSame(['A' => '1'], $loaded->getValues());
        $this->assertSame(['A' => '1', 'B' => '2'], $extended->getValues());
        $this->assertSame([], $reduced->getValues());
    }

    public function testStoreDoesNotCallPutenvByDefault(): void
    {
        (new Dotenv())->load('DOTENV_T_A=1')->store();

        $this->assertSame('1', $_ENV['DOTENV_T_A']);
        $this->assertFalse(getenv('DOTENV_T_A'));
    }

    public function testStoreRemovesUnsetValues(): void
    {
        $dotenv = new Dotenv([Dotenv::OPT_UNSAFE => true]);
        $dotenv->load('DOTENV_T_A=1')->store();
        $this->assertSame('1', getenv('DOTENV_T_A'));

        $dotenv->load('DOTENV_T_A=1')->withoutValue('DOTENV_T_A')->store();

        $this->assertArrayNotHasKey('DOTENV_T_A', $_ENV);
        $this->assertFalse(getenv('DOTENV_T_A'));
    }

    public function testValuesOfAFileAreInterpolated(): void
    {
        $dotenv = (new Dotenv())->load(__DIR__ . '/.env.interpolation');

        $this->assertSame('mysql://localhost/app', $dotenv->get('DB_URL'));
        $this->assertSame('host is localhost', $dotenv->get('QUOTED'));
        $this->assertSame('host=localhost', $dotenv->get('MULTI'));
        $this->assertSame('${DOTENV_T_NOT_DEFINED}', $dotenv->get('UNKNOWN'));
    }

    public function testSingleQuotedValuesAreLiteral(): void
    {
        $dotenv = (new Dotenv())->load(__DIR__ . '/.env.interpolation', "INLINE='\${DB_HOST}'");

        $this->assertSame('${DB_HOST}', $dotenv->get('LITERAL'));
        $this->assertSame('host=${DB_HOST}', $dotenv->get('RAW_MULTI'));
        $this->assertSame('${DB_HOST}', $dotenv->get('INLINE'));
    }

    public function testInterpolationPrefersTheRealEnvironment(): void
    {
        putenv('DOTENV_T_A=from-env');

        $dotenv = (new Dotenv())->load("DOTENV_T_A=from-file\nB=\${DOTENV_T_A}");

        $this->assertSame('from-env', $dotenv->get('B'));
    }

    public function testStoreNeverReplacesTheRealEnvironment(): void
    {
        putenv('DOTENV_T_A=from-server');

        (new Dotenv([Dotenv::OPT_UNSAFE => true]))->load("DOTENV_T_A=from-file\nKEY_TEST=x")->store();

        $this->assertSame('from-server', $_ENV['DOTENV_T_A']);
        $this->assertSame('from-server', getenv('DOTENV_T_A'));
        $this->assertSame('x', $_ENV['KEY_TEST']);

        (new Dotenv([Dotenv::OPT_OVERRIDE => true]))->load('DOTENV_T_A=from-file')->store();

        $this->assertSame('from-file', $_ENV['DOTENV_T_A']);
    }

    public function testStoreUpdatesItsOwnValues(): void
    {
        foreach ([false, true] as $unsafe) {
            $dotenv = (new Dotenv([Dotenv::OPT_UNSAFE => $unsafe]))->load('KEY_TEST=1');
            $dotenv->store();
            $dotenv->withValue('KEY_TEST', '2')->store();

            $this->assertSame('2', $_ENV['KEY_TEST']);
        }
    }

    public function testQuotedValueMayHoldSeveralLines(): void
    {
        $dotenv = (new Dotenv())->load("A=\"line 1\nB=not a key\"\nC='x\ny' # comment\nD=\"alone\nE=e");

        $this->assertSame(
            ['A' => "line 1\nB=not a key", 'C' => "x\ny", 'D' => '"alone', 'E' => 'e'],
            $dotenv->getValues()
        );
    }

    public function testHashAfterAQuoteInsideAValueIsNotAComment(): void
    {
        $dotenv = (new Dotenv())->load("A=ab\"#c\nB=it's#1 # comment\nC=x=#y");

        $this->assertSame(['A' => 'ab"#c', 'B' => "it's#1", 'C' => 'x=#y'], $dotenv->getValues());
    }

    public function testByteOrderMarkIsIgnored(): void
    {
        $this->assertSame(['A' => '1'], (new Dotenv())->load("\u{FEFF}A=1")->getValues());
    }

    public function testUtf16IsRefused(): void
    {
        $this->expectException(RuntimeException::class);

        (new Dotenv())->load("A\0=\x001\0");
    }

    public function testEmptyArgumentAndDirectoryAreSkipped(): void
    {
        $this->assertSame([], (new Dotenv())->load('', __DIR__)->getValues());
    }

    public function testHugeValueIsReadInFull(): void
    {
        $value = str_repeat('x', 3_000_000);

        $this->assertSame($value, (new Dotenv())->load("A=\"\"\"$value\"\"\"")->get('A'));
    }

    public function testKeyWithATrailingNewlineIsRefused(): void
    {
        $this->expectException(RuntimeException::class);

        (new Dotenv())->withValue("KEY\n", 'x');
    }

    public function testNonAsciiValueBeforeAHash(): void
    {
        // The last byte of "\u{E0}" is A0, a horizontal space for a regex without the u modifier
        $this->assertSame("voil\u{E0}#2024", (new Dotenv())->load("A=voil\u{E0}#2024")->get('A'));
    }

    public function testAQuotedValueMayHoldItsOwnQuote(): void
    {
        $dotenv = (new Dotenv())->load("A=\"a\"b #c\" # comment\nB='it's # in'\nC=\"x\" # say \"hi\"");

        $this->assertSame(['A' => 'a"b #c', 'B' => "it's # in", 'C' => 'x'], $dotenv->getValues());
    }

    public function testStoreOfAnotherInstanceReplacesTheValue(): void
    {
        foreach (['1', '2'] as $value) {
            (new Dotenv([Dotenv::OPT_UNSAFE => true]))->load("KEY_TEST=$value")->store();

            $this->assertSame($value, getenv('KEY_TEST'));
            $this->assertSame($value, $_ENV['KEY_TEST']);
        }
    }

    public function testTheRequestIsNotTheEnvironment(): void
    {
        $_ENV['HTTP_HOST'] = $_ENV['SERVER_NAME'] = 'evil.example';

        try {
            $dotenv = (new Dotenv())->load("SERVER_NAME=example.com\nA=\${SERVER_NAME}\nB=\${HTTP_HOST}");

            $this->assertSame('example.com', $dotenv->get('A'));
            $this->assertSame('${HTTP_HOST}', $dotenv->get('B'));
        } finally {
            unset($_ENV['HTTP_HOST'], $_ENV['SERVER_NAME']);
        }
    }

    public function testEmptyPathIsMissingInStrictMode(): void
    {
        $this->expectException(RuntimeException::class);

        (new Dotenv([Dotenv::OPT_STRICT_FILES => true]))->load('');
    }
}
