<?php

namespace App\Support\Docs;

use Illuminate\Support\Str;

/**
 * Builds the same API request in several languages, so a reader can copy
 * working code for their stack instead of translating a JSON body by hand.
 *
 * Path parameters such as {id} become variables in each language. A request
 * that needs a signed-in user sends the access token as a Bearer header.
 */
class RequestSnippets
{
    public const BASE_URL = 'https://penniepal.com/api/v1';

    /** Tab id => label, in display order. The first one is the default. */
    public const LANGUAGES = [
        'http' => 'HTTP',
        'curl' => 'cURL',
        'javascript' => 'JavaScript',
        'swift' => 'Swift',
        'kotlin' => 'Kotlin',
        'dart' => 'Dart',
    ];

    /** The highlighter class each tab's code gets. */
    public const HIGHLIGHT = [
        'http' => 'http',
        'curl' => 'bash',
        'javascript' => 'javascript',
        'swift' => 'swift',
        'kotlin' => 'kotlin',
        'dart' => 'dart',
    ];

    private ?string $json;

    public function __construct(
        private string $method,
        private string $path,
        ?string $body,
        private bool $authenticated,
    ) {
        $this->json = $body === null ? null : self::pretty($body);
    }

    /**
     * @return array<string, string> language => code
     */
    public function all(): array
    {
        $snippets = [];

        foreach (array_keys(self::LANGUAGES) as $language) {
            $snippets[$language] = $this->{$language}();
        }

        return $snippets;
    }

    public function http(): string
    {
        $lines = [$this->method.' '.parse_url(self::BASE_URL, PHP_URL_PATH).$this->path.' HTTP/1.1', 'Host: '.parse_url(self::BASE_URL, PHP_URL_HOST)];

        if ($this->authenticated) {
            $lines[] = 'Authorization: Bearer <access-token>';
        }

        $lines[] = 'Accept: application/json';

        if ($this->json !== null) {
            $lines[] = 'Content-Type: application/json';
            $lines[] = '';
            $lines[] = $this->json;
        }

        return implode("\n", $lines);
    }

    public function curl(): string
    {
        $url = self::BASE_URL.$this->path(fn (string $name) => '$'.Str::upper(Str::snake($name)));
        $first = 'curl'.($this->method === 'GET' ? '' : ' -X '.$this->method).' "'.$url.'"';

        $lines = [$first];

        if ($this->authenticated) {
            $lines[] = '  -H "Authorization: Bearer $ACCESS_TOKEN"';
        }

        $lines[] = '  -H "Accept: application/json"';

        if ($this->json !== null) {
            $lines[] = '  -H "Content-Type: application/json"';
            $lines[] = "  -d '".str_replace("'", "'\\''", $this->json)."'";
        }

        return implode(" \\\n", $lines);
    }

    public function javascript(): string
    {
        $url = self::BASE_URL.$this->path(fn (string $name) => '${'.$name.'}');
        $quoted = str_contains($url, '${') ? '`'.$url.'`' : "'".$url."'";

        $options = ["  method: '{$this->method}',", '  headers: {'];

        if ($this->authenticated) {
            $options[] = '    Authorization: `Bearer ${accessToken}`,';
        }

        $options[] = "    Accept: 'application/json',";

        if ($this->json !== null) {
            $options[] = "    'Content-Type': 'application/json',";
        }

        $options[] = '  },';

        if ($this->json !== null) {
            $options[] = '  body: JSON.stringify('.self::indent($this->json, '  ').'),';
        }

        return "const response = await fetch({$quoted}, {\n".implode("\n", $options)."\n});\n\nconst json = await response.json();";
    }

    public function swift(): string
    {
        $url = self::BASE_URL.$this->path(fn (string $name) => '\('.$name.')');

        $lines = [
            'var request = URLRequest(url: URL(string: "'.$url.'")!)',
            'request.httpMethod = "'.$this->method.'"',
        ];

        if ($this->authenticated) {
            $lines[] = 'request.setValue("Bearer \(accessToken)", forHTTPHeaderField: "Authorization")';
        }

        $lines[] = 'request.setValue("application/json", forHTTPHeaderField: "Accept")';

        if ($this->json !== null) {
            $lines[] = 'request.setValue("application/json", forHTTPHeaderField: "Content-Type")';
            // A raw string (#"""), so backslashes in the JSON stay as they are.
            $lines[] = "request.httpBody = #\"\"\"\n".$this->json."\n\"\"\"#.data(using: .utf8)";
        }

        $lines[] = '';
        $lines[] = 'let (data, response) = try await URLSession.shared.data(for: request)';

        return implode("\n", $lines);
    }

    public function kotlin(): string
    {
        $url = self::BASE_URL.$this->path(fn (string $name) => '$'.$name);
        $lines = [];
        $hasBody = $this->json !== null;

        if ($hasBody) {
            // In a Kotlin raw string "$" starts a template, so a literal one is written ${'$'}.
            $json = str_replace('$', '${\'$\'}', $this->json);
            $lines[] = 'val body = """';
            $lines[] = '    '.self::indent($json, '    ');
            $lines[] = '""".trimIndent().toRequestBody("application/json".toMediaType())';
            $lines[] = '';
        }

        $lines[] = 'val request = Request.Builder()';
        $lines[] = '    .url("'.$url.'")';

        if ($this->authenticated) {
            $lines[] = '    .header("Authorization", "Bearer $accessToken")';
        }

        $lines[] = '    .header("Accept", "application/json")';
        $lines[] = '    '.match ($this->method) {
            'GET' => '.get()',
            'DELETE' => $hasBody ? '.delete(body)' : '.delete()',
            default => '.'.Str::lower($this->method).'('.($hasBody ? 'body' : '"".toRequestBody()').')',
        };
        $lines[] = '    .build()';
        $lines[] = '';
        $lines[] = 'val response = client.newCall(request).execute()';

        return implode("\n", $lines);
    }

    public function dart(): string
    {
        $url = self::BASE_URL.$this->path(fn (string $name) => '$'.$name);

        $lines = ['final response = await http.'.Str::lower($this->method).'(', "  Uri.parse('{$url}'),", '  headers: {'];

        if ($this->authenticated) {
            $lines[] = "    'Authorization': 'Bearer \$accessToken',";
        }

        $lines[] = "    'Accept': 'application/json',";

        if ($this->json !== null) {
            $lines[] = "    'Content-Type': 'application/json',";
        }

        $lines[] = '  },';

        if ($this->json !== null) {
            // A JSON object is a valid Dart map literal once "$" is escaped.
            $lines[] = '  body: jsonEncode('.self::indent(str_replace('$', '\$', $this->json), '  ').'),';
        }

        $lines[] = ');';

        return implode("\n", $lines);
    }

    /**
     * The path with each {param} replaced by the language's variable syntax.
     *
     * @param  callable(string): string  $variable
     */
    private function path(callable $variable): string
    {
        return preg_replace_callback('/\{(\w+)\}/', fn (array $match) => $variable($match[1]), $this->path);
    }

    private static function pretty(string $body): string
    {
        $decoded = json_decode($body);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return trim($body);
        }

        // Two-space indent, like the samples in the docs.
        $json = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return preg_replace_callback('/^ +/m', fn (array $match) => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json);
    }

    /** Indents every line but the first, for a block placed after other code on its line. */
    private static function indent(string $text, string $prefix): string
    {
        return str_replace("\n", "\n".$prefix, $text);
    }
}
