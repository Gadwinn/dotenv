<?php

declare(strict_types=1);

namespace G\Dotenv;

use RuntimeException;

class Dotenv implements DotenvInterface
{
    /**
     * @var array<string,string>
     */
    protected array $data = [];

    /**
     * @var array<string,null>
     */
    protected array $dataUnset = [];

    /**
     * @var array<string,mixed>
     */
    protected array $options = [];

    /**
     * Values given to putenv() by store(): they are not part of the real environment. Shared by all
     * the instances, as the environment is.
     *
     * @var array<string,string>
     */
    private static array $exported = [];

    protected const DOUBLE_QUOTE = '"';
    protected const SINGLE_QUOTE = "'";
    protected const TRIPLE_QUOTE_MIN_LEN = 6;
    protected const QUOTED_MIN_LEN = 2;
    protected const UTF8_BOM = "\u{FEFF}";
    /** What a web server gives as environment variables but is about the request (RFC 3875) */
    protected const REGEX_REQUEST_KEY = '/^(?:(?:HTTP|REDIRECT|REMOTE|REQUEST|SERVER)_\w*|AUTH_TYPE|CONTENT_LENGTH'
        . '|CONTENT_TYPE|DOCUMENT_URI|GATEWAY_INTERFACE|PATH_INFO|PATH_TRANSLATED|QUERY_STRING|SCRIPT_NAME)$/Di';
    protected const REGEX_KEY = '[a-zA-Z_][\w]*';
    protected const REGEX_EXTRACT = '/^[ \t]*(?:export[ \t]+)?' // optional export keyword
        . '(?P<key>[a-zA-Z_]\w*)' // key
        . '[ \t]*=[ \t]*(?:' // equal sign
        // quoted value, possibly on several lines, alone on its line or before a comment
        . '(?P<quoted>\'\'\'(?:[^\']++|\'(?!\'\'))*+\'\'\'|"""(?:[^"]++|"(?!""))*+"""|\'[^\']*+\'|"[^"]*+")'
        . '[ \t]*(?:#.*)?$|(?P<plain>.*)$)/mi'; // anything else, up to the end of the line

    /** A value which holds its own quote, up to the last one of the line */
    protected const REGEX_LAST_QUOTE = '/^(["\']).*\1(?=[ \t]*(?:#.*)?$)/D';
    protected const REGEX_COMMENT = '/(?:^|[ \t])#.*$/D'; // a # at the start of the value or after a space

    /**
     * Permit to use putenv()
     */
    public const OPT_UNSAFE = 'unsafe';

    /**
     * Let store() replace the variables already defined in the real environment
     */
    public const OPT_OVERRIDE = 'override';

    /**
     * Enable cascading file loading (load and merge multiple files)
     * or stop after the first file found
     */
    public const OPT_CASCADE_FILES = 'cascade_files';

    /**
     * Throw exception when file is not found
     */
    public const OPT_STRICT_FILES = 'strict_files';

    public const DEFAULT_ENV_FILES = ['.env', '.env.local', '.env.${APP_ENV}', '.env.${APP_ENV}.local'];

    /**
     * @param array<string,mixed> $options Options:
     * - OPT_UNSAFE: bool _(false)_ - Permit to use putenv() - _(Not recommended)_
     * - OPT_OVERRIDE: bool _(false)_ - Let store() replace the variables of the real environment
     * - OPT_CASCADE_FILES: bool _(true)_ - Enable cascading file loading, or stop after first file found
     * - OPT_STRICT_FILES: bool _(false)_ - Throw exception when file is not found
     * @return void
     */
    public function __construct(
        array $options = []
    ) {
        $defaultOptions = [
            self::OPT_UNSAFE => false,
            self::OPT_OVERRIDE => false,
            self::OPT_CASCADE_FILES => true,
            self::OPT_STRICT_FILES => false,
        ];
        $this->options = array_merge($defaultOptions, array_intersect_key($options, $defaultOptions));
    }

    public function load(string ...$string): DotenvInterface
    {
        $dotenv = clone $this;

        foreach ($string as $content) {
            // Placeholders of a path are resolved here, those of the values in parse().
            $s = $dotenv->interpolate($content);

            if ($s === '') { // realpath('') is the current directory
                if ($dotenv->options[self::OPT_STRICT_FILES]) {
                    throw new RuntimeException('File not found: the path is empty');
                }
                continue;
            }
            if ($dotenv->isPotentialFilename($s)) {
                $realpath = realpath($s);
                if ($realpath !== false && !is_dir($realpath) && is_readable($realpath)) {
                    // Load the found file
                    $content = file_get_contents($realpath);

                    if ($content === false) {
                        throw new RuntimeException('File not readable: ' . $realpath);
                    }

                    if ($content !== '') {
                        $dotenv->parse($content);
                    }

                    // If not cascading, return after first file
                    if (!$dotenv->options[self::OPT_CASCADE_FILES]) {
                        break;
                    }
                    continue;
                } else {
                    // GLOB_BRACE does not exist on every platform (e.g. Alpine Linux)
                    $paths = glob($s) ?: (defined('GLOB_BRACE') ? glob($s, GLOB_BRACE) : []);

                    if ($paths) {
                        $paths = array_filter($paths, fn($p) => is_file($p) && is_readable($p));
                    }

                    if ($paths) {
                        /** @var self */
                        $dotenv = $dotenv->load(...$paths);

                        if (!$dotenv->options[self::OPT_CASCADE_FILES]) {
                            break;
                        }
                        continue;
                    } elseif ($dotenv->options[self::OPT_STRICT_FILES]) {
                        throw new RuntimeException('File not found: ' . $s);
                    }
                }
            }

            if (strpos($content, '=') !== false) {
                $dotenv->parse($content);
            }
        }

        return $dotenv;
    }

    /**
     * Replaces the ${VAR} placeholders with the value found in getenv(), $_ENV
     * or the keys already loaded (in that order). An unknown variable is left as is.
     */
    protected function interpolate(string $string): string
    {
        return preg_replace_callback(
            '/\$\{(' . self::REGEX_KEY . ')}/',
            function (array $matches): string {
                $env = $this->getRealEnv($matches[1]);
                if ($env !== false) {
                    return $env;
                }

                $superGlobal = $this->isRequestKey($matches[1]) ? null : $_ENV[$matches[1]] ?? null;
                return is_string($superGlobal) ? $superGlobal : $this->get($matches[1], $matches[0]);
            },
            $string
        ) ?? $string;
    }

    /**
     * Reads the real environment. Under CGI and FPM, getenv() also gives the variables of the request
     * (HTTP_*, SERVER_NAME...): the client must not choose the value of a variable.
     */
    protected function getRealEnv(string $key): string|false
    {
        return getenv($key, $this->isRequestKey($key));
    }

    private function isRequestKey(string $key): bool
    {
        return preg_match(self::REGEX_REQUEST_KEY, $key) === 1;
    }

    protected function stripQuotes(string $value): string
    {
        // Triple-quoted multiline block: strip the 3-char delimiters and surrounding newlines
        $tripleDouble = str_repeat(self::DOUBLE_QUOTE, 3);
        $tripleSingle = str_repeat(self::SINGLE_QUOTE, 3);
        if (
            strlen($value) >= self::TRIPLE_QUOTE_MIN_LEN &&
            (
                str_starts_with($value, $tripleDouble) ||
                str_starts_with($value, $tripleSingle)
            )
        ) {
            return trim(substr($value, 3, -3), "\n\r");
        }
        // Single or double-quoted: strip exactly the outer pair of matching quotes
        if (
            strlen($value) >= self::QUOTED_MIN_LEN && ($value[0] === self::DOUBLE_QUOTE ||
                $value[0] === self::SINGLE_QUOTE) && $value[-1] === $value[0]
        ) {
            return substr($value, 1, -1);
        }
        // Unquoted: remove leading/trailing control characters
        return trim($value, "\n\r\x00");
    }

    protected function isPotentialFilename(string $path): bool
    {
        // Strings with chars invalid in filenames or with newlines are not filenames
        if (preg_match('/[<>"|\n\0]/', $path)) {
            return false;
        }
        // Strings matching KEY=VALUE pattern at the start are inline env content, not file paths
        if (preg_match('/^\s*(?:export\s+)?[a-zA-Z_][\w]*\s*=/', $path)) {
            return false;
        }
        return true;
    }

    /**
     * @param string $content
     *
     * @return Dotenv
     * @throws RuntimeException When the content is not text, or too large for the parser
     */
    protected function parse(string $content): self
    {
        if (str_starts_with($content, self::UTF8_BOM)) {
            $content = substr($content, strlen(self::UTF8_BOM));
        }

        if (str_contains($content, "\0")) {
            throw new RuntimeException('Content not readable: a UTF-8 text is expected (UTF-16 or binary given)');
        }

        $count = preg_match_all(
            self::REGEX_EXTRACT,
            str_replace(["\r\n", "\r"], "\n", $content), // files saved with Windows or old Mac line endings
            $matches,
            PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL
        );
        if ($count === false) {
            throw new RuntimeException('Content not parsable: ' . preg_last_error_msg());
        }

        foreach ($matches as $match) {
            $raw = $match['quoted'] ?? '';
            if ($raw === '') {
                $plain = $match['plain'] ?? '';
                $raw = preg_match(self::REGEX_LAST_QUOTE, $plain, $quoted) === 1
                    ? $quoted[0]
                    : trim((string) preg_replace(self::REGEX_COMMENT, '', $plain));
            }

            $value = $this->stripQuotes($raw);

            // Like in a shell, a single-quoted value is literal.
            if (!str_starts_with($raw, self::SINGLE_QUOTE)) {
                $value = $this->interpolate($value);
            }

            $this->setValue($match['key'], $value);
        }

        return $this;
    }

    public function getValues(): array
    {
        return $this->data;
    }

    public function get(string $key, string $default = ''): string
    {
        return $this->data[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return isset($this->data[$key]);
    }

    public function withValue(string $key, string $value): DotenvInterface
    {
        $dotenv = clone $this;
        $dotenv->setValue($key, $value);
        return $dotenv;
    }

    /**
     * @param string $key
     * @param string $value
     *
     * @return Dotenv
     * @throws RuntimeException
     */
    protected function setValue(string $key, string $value): self
    {
        if (!preg_match('/^' . self::REGEX_KEY . '$/D', $key)) {
            throw new RuntimeException('Invalid key: ' . $key);
        }

        unset($this->dataUnset[$key]);
        $this->data[$key] = $value;
        return $this;
    }

    public function withoutValue(string $key): DotenvInterface
    {
        $dotenv = clone $this;
        $dotenv->unsetValue($key);
        return $dotenv;
    }

    /**
     * @param string $key
     *
     * @return Dotenv
     */
    protected function unsetValue(string $key): self
    {
        unset($this->data[$key]);
        $this->dataUnset[$key] = null;
        return $this;
    }

    public function store(): bool
    {
        foreach ($this->dataUnset as $key => $value) {
            $this->unsetEnv($key);
        }
        $this->dataUnset = [];

        foreach ($this->data as $key => $value) {
            $this->putEnv($key, $value);
        }

        return true;
    }

    /**
     * @param string $key
     *
     * @return void
     */
    protected function unsetEnv(string $key): void
    {
        unset($_ENV[$key]);
        if ($this->options[self::OPT_UNSAFE]) {
            putenv($key);
            unset(self::$exported[$key]);
        }
    }

    /**
     * @param string $key
     * @param string $value
     *
     * @return void
     */
    protected function putEnv(string $key, string $value): void
    {
        if (!$this->options[self::OPT_OVERRIDE]) {
            $env = $this->getRealEnv($key);
            if ($env !== false && $env !== (self::$exported[$key] ?? null)) {
                $_ENV[$key] = $env;

                return;
            }
        }

        $_ENV[$key] = $value;
        if ($this->options[self::OPT_UNSAFE]) {
            putenv("$key=$value");
            self::$exported[$key] = $value;
        }
    }
}
