<?php

namespace App\Support\Docs;

use Illuminate\Support\Str;

/**
 * Builds the same API request in several languages, so a reader can copy
 * working code for their stack instead of translating a JSON body by hand.
 *
 * - The path is relative to BASE_URL ("/accounts"), or a full URL for the
 *   few endpoints outside the API prefix. It may carry a query string.
 * - Path parameters such as {id} become variables in each language.
 * - The body is JSON, or a multipart form written one field per line as
 *   "name=value", with "name=@file.csv" for a file.
 * - A request that needs a signed-in user sends the access token as a Bearer
 *   header.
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

    /** The highlighter language each tab's code gets. */
    public const HIGHLIGHT = [
        'http' => 'http',
        'curl' => 'bash',
        'javascript' => 'javascript',
        'swift' => 'swift',
        'kotlin' => 'kotlin',
        'dart' => 'dart',
    ];

    private const BOUNDARY = '----PenniepalBoundary';

    private string $url;

    private ?string $json = null;

    /** @var list<array{name: string, value: string, file: bool}> */
    private array $form = [];

    public function __construct(
        private string $method,
        string $path,
        ?string $body,
        private bool $authenticated,
    ) {
        $this->url = str_starts_with($path, 'http') ? $path : self::BASE_URL.$path;

        $body = $body === null ? '' : trim($body);

        if ($body !== '') {
            $this->form = self::form($body);
            $this->json = $this->form === [] ? self::pretty($body) : null;
        }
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
        $parts = parse_url($this->url);
        $lines = [$this->method.' '.$parts['path'].(isset($parts['query']) ? '?'.$parts['query'] : '').' HTTP/1.1', 'Host: '.$parts['host']];

        if ($this->authenticated) {
            $lines[] = 'Authorization: Bearer <access-token>';
        }

        $lines[] = 'Accept: application/json';

        if ($this->json !== null) {
            $lines[] = 'Content-Type: application/json';
            $lines[] = '';
            $lines[] = $this->json;
        }

        if ($this->form !== []) {
            $lines[] = 'Content-Type: multipart/form-data; boundary='.self::BOUNDARY;
            $lines[] = '';

            foreach ($this->form as $field) {
                $lines[] = '--'.self::BOUNDARY;
                $lines[] = 'Content-Disposition: form-data; name="'.$field['name'].'"'.($field['file'] ? '; filename="'.$field['value'].'"' : '');

                if ($field['file']) {
                    $lines[] = 'Content-Type: '.self::mime($field['value']);
                }

                $lines[] = '';
                $lines[] = $field['file'] ? '<file contents>' : $field['value'];
            }

            $lines[] = '--'.self::BOUNDARY.'--';
        }

        return implode("\n", $lines);
    }

    public function curl(): string
    {
        $url = $this->url(fn (string $name) => '$'.Str::upper(Str::snake($name)));
        $lines = ['curl'.($this->method === 'GET' || ($this->method === 'POST' && $this->form !== []) ? '' : ' -X '.$this->method).' "'.$url.'"'];

        if ($this->authenticated) {
            $lines[] = '  -H "Authorization: Bearer $ACCESS_TOKEN"';
        }

        $lines[] = '  -H "Accept: application/json"';

        if ($this->json !== null) {
            $lines[] = '  -H "Content-Type: application/json"';
            $lines[] = "  -d '".str_replace("'", "'\\''", $this->json)."'";
        }

        foreach ($this->form as $field) {
            $lines[] = '  -F "'.$field['name'].'='.($field['file'] ? '@' : '').addcslashes($field['value'], '"\\$`').'"';
        }

        return implode(" \\\n", $lines);
    }

    public function javascript(): string
    {
        $url = $this->url(fn (string $name) => '${'.$name.'}');
        $quoted = str_contains($url, '${') ? '`'.$url.'`' : "'".$url."'";
        $lines = [];

        if ($this->form !== []) {
            $lines[] = 'const form = new FormData();';

            foreach ($this->form as $field) {
                $lines[] = $field['file']
                    ? "form.append('{$field['name']}', file); // a File; in React Native { uri, name: '{$field['value']}', type: '".self::mime($field['value'])."' }"
                    : "form.append('{$field['name']}', ".self::jsString($field['value']).');';
            }

            $lines[] = '';
        }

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
        } elseif ($this->form !== []) {
            // fetch sets the multipart Content-Type, with its boundary, itself.
            $options[] = '  body: form,';
        }

        $lines[] = "const response = await fetch({$quoted}, {\n".implode("\n", $options)."\n});";
        $lines[] = '';
        $lines[] = 'const json = await response.json();';

        return implode("\n", $lines);
    }

    public function swift(): string
    {
        $url = $this->url(fn (string $name) => '\('.$name.')');
        $lines = [];

        if ($this->form !== []) {
            $lines[] = 'let boundary = UUID().uuidString';
        }

        $lines[] = 'var request = URLRequest(url: URL(string: "'.$url.'")!)';
        $lines[] = 'request.httpMethod = "'.$this->method.'"';

        if ($this->authenticated) {
            $lines[] = 'request.setValue("Bearer \(accessToken)", forHTTPHeaderField: "Authorization")';
        }

        $lines[] = 'request.setValue("application/json", forHTTPHeaderField: "Accept")';

        if ($this->json !== null) {
            $lines[] = 'request.setValue("application/json", forHTTPHeaderField: "Content-Type")';
            // A raw string (#"""), so backslashes in the JSON stay as they are.
            $lines[] = "request.httpBody = #\"\"\"\n".$this->json."\n\"\"\"#.data(using: .utf8)";
        }

        if ($this->form !== []) {
            $lines[] = 'request.setValue("multipart/form-data; boundary=\(boundary)", forHTTPHeaderField: "Content-Type")';
            $lines[] = '';
            $lines[] = 'var body = Data()';

            foreach ($this->form as $field) {
                $lines[] = 'body.append(Data("--\(boundary)\r\n".utf8))';

                if ($field['file']) {
                    $lines[] = 'body.append(Data("Content-Disposition: form-data; name=\"'.$field['name'].'\"; filename=\"'.$field['value'].'\"\r\n".utf8))';
                    $lines[] = 'body.append(Data("Content-Type: '.self::mime($field['value']).'\r\n\r\n".utf8))';
                    $lines[] = 'body.append(try Data(contentsOf: fileURL))';
                    $lines[] = 'body.append(Data("\r\n".utf8))';
                } else {
                    $lines[] = 'body.append(Data("Content-Disposition: form-data; name=\"'.$field['name'].'\"\r\n\r\n'.addcslashes($field['value'], '"\\').'\r\n".utf8))';
                }
            }

            $lines[] = 'body.append(Data("--\(boundary)--\r\n".utf8))';
            $lines[] = '';
            $lines[] = 'let (data, response) = try await URLSession.shared.upload(for: request, from: body)';

            return implode("\n", $lines);
        }

        $lines[] = '';
        $lines[] = 'let (data, response) = try await URLSession.shared.data(for: request)';

        return implode("\n", $lines);
    }

    public function kotlin(): string
    {
        $url = $this->url(fn (string $name) => '$'.$name);
        $lines = [];
        $hasBody = $this->json !== null || $this->form !== [];

        if ($this->json !== null) {
            // In a Kotlin raw string "$" starts a template, so a literal one is written ${'$'}.
            $json = str_replace('$', '${\'$\'}', $this->json);
            $lines[] = 'val body = """';
            $lines[] = '    '.self::indent($json, '    ');
            $lines[] = '""".trimIndent().toRequestBody("application/json".toMediaType())';
            $lines[] = '';
        }

        if ($this->form !== []) {
            $lines[] = 'val body = MultipartBody.Builder()';
            $lines[] = '    .setType(MultipartBody.FORM)';

            foreach ($this->form as $field) {
                $lines[] = $field['file']
                    ? '    .addFormDataPart("'.$field['name'].'", "'.$field['value'].'", file.asRequestBody("'.self::mime($field['value']).'".toMediaType()))'
                    : '    .addFormDataPart("'.$field['name'].'", "'.addcslashes($field['value'], '"\\$').'")';
            }

            $lines[] = '    .build()';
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
        $url = $this->url(fn (string $name) => '$'.$name);

        if ($this->form !== []) {
            $lines = ["final request = http.MultipartRequest('{$this->method}', Uri.parse('{$url}'))"];

            if ($this->authenticated) {
                $lines[] = "  ..headers['Authorization'] = 'Bearer \$accessToken'";
            }

            $lines[] = "  ..headers['Accept'] = 'application/json'";

            foreach ($this->form as $field) {
                $lines[] = $field['file']
                    ? "  ..files.add(await http.MultipartFile.fromPath('{$field['name']}', '{$field['value']}'))"
                    : "  ..fields['{$field['name']}'] = ".self::dartString($field['value']);
            }

            $lines[count($lines) - 1] .= ';';
            $lines[] = '';
            $lines[] = 'final response = await http.Response.fromStream(await request.send());';

            return implode("\n", $lines);
        }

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
     * The URL with each {param} replaced by the language's variable syntax.
     *
     * @param  callable(string): string  $variable
     */
    private function url(callable $variable): string
    {
        return preg_replace_callback('/\{(\w+)\}/', fn (array $match) => $variable($match[1]), $this->url);
    }

    /**
     * A body written as "name=value" lines is a multipart form.
     *
     * @return list<array{name: string, value: string, file: bool}>
     */
    private static function form(string $body): array
    {
        $fields = [];

        foreach (preg_split('/\R/', $body) as $line) {
            if (! preg_match('/^(\w+)=(@?)(.*)$/', trim($line), $match)) {
                return [];
            }

            $fields[] = ['name' => $match[1], 'value' => $match[3], 'file' => $match[2] === '@'];
        }

        return $fields;
    }

    private static function pretty(string $body): string
    {
        $decoded = json_decode($body);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return $body;
        }

        // Two-space indent, like the samples in the docs.
        $json = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return preg_replace_callback('/^ +/m', fn (array $match) => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json);
    }

    private static function mime(string $file): string
    {
        return match (Str::lower(pathinfo($file, PATHINFO_EXTENSION))) {
            'csv' => 'text/csv',
            'pdf' => 'application/pdf',
            'json' => 'application/json',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            default => 'application/octet-stream',
        };
    }

    private static function jsString(string $value): string
    {
        return "'".addcslashes($value, "'\\")."'";
    }

    private static function dartString(string $value): string
    {
        return "'".addcslashes($value, "'\\$")."'";
    }

    /** Indents every line but the first, for a block placed after other code on its line. */
    private static function indent(string $text, string $prefix): string
    {
        return str_replace("\n", "\n".$prefix, $text);
    }
}
