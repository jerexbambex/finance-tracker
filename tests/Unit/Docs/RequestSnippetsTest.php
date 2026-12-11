<?php

use App\Support\Docs\RequestSnippets;

test('path parameters become variables in each language', function () {
    $snippets = (new RequestSnippets('DELETE', '/goals/{id}/contributions/{contributionId}', null, true))->all();

    expect($snippets['http'])->toStartWith('DELETE /api/v1/goals/{id}/contributions/{contributionId} HTTP/1.1')
        ->and($snippets['curl'])->toContain('"https://penniepal.com/api/v1/goals/$ID/contributions/$CONTRIBUTION_ID"')
        ->and($snippets['javascript'])->toContain('fetch(`https://penniepal.com/api/v1/goals/${id}/contributions/${contributionId}`')
        ->and($snippets['swift'])->toContain('URL(string: "https://penniepal.com/api/v1/goals/\(id)/contributions/\(contributionId)")')
        ->and($snippets['kotlin'])->toContain('.url("https://penniepal.com/api/v1/goals/$id/contributions/$contributionId")')
        ->and($snippets['kotlin'])->toContain('.delete()')
        ->and($snippets['dart'])->toContain("http.delete(\n  Uri.parse('https://penniepal.com/api/v1/goals/\$id/contributions/\$contributionId'),");
});

test('a request without a body sends no content type', function () {
    foreach ((new RequestSnippets('GET', '/accounts', null, true))->all() as $language => $code) {
        expect($code)->not->toContain('Content-Type', $language);
    }

    expect((new RequestSnippets('GET', '/accounts', null, true))->curl())
        ->toBe("curl \"https://penniepal.com/api/v1/accounts\" \\\n  -H \"Authorization: Bearer \$ACCESS_TOKEN\" \\\n  -H \"Accept: application/json\"");
});

test('a public request sends no token', function () {
    foreach ((new RequestSnippets('POST', '/auth/login', '{"email": "a@b.c"}', false))->all() as $language => $code) {
        expect($code)->not->toContain('Bearer', $language);
    }
});

test('the body is escaped for each language', function () {
    $snippets = (new RequestSnippets('POST', '/notes', '{"text": "it\'s $5 \\\\ off"}', true))->all();

    expect($snippets['curl'])->toContain("\"it'\\''s \$5 \\\\ off\"")
        ->and($snippets['kotlin'])->toContain('"it\'s ${\'$\'}5 \\\\ off"')
        ->and($snippets['dart'])->toContain('"it\'s \$5 \\\\ off"')
        ->and($snippets['swift'])->toContain("#\"\"\"\n{\n  \"text\": \"it's \$5 \\\\ off\"\n}\n\"\"\"#");
});

test('put and patch without a body still send one in Kotlin', function () {
    expect((new RequestSnippets('PATCH', '/notifications/read', null, true))->kotlin())->toContain('.patch("".toRequestBody())');
});

test('a body that is not valid JSON is shown as written', function () {
    expect((new RequestSnippets('POST', '/x', "  { nope }\n", true))->http())->toEndWith("\n\n{ nope }");
});

test('name=value lines make a multipart form', function () {
    $snippets = (new RequestSnippets('POST', '/statements', "file=@bank.pdf\nnote=It's \"mine\"", true))->all();

    expect($snippets['http'])->toContain("name=\"file\"; filename=\"bank.pdf\"\nContent-Type: application/pdf")
        ->and($snippets['curl'])->toContain('-F "file=@bank.pdf"')->toContain('-F "note=It\'s \"mine\""')->not->toContain('-X POST')
        ->and($snippets['javascript'])->toContain("form.append('note', 'It\\'s \"mine\"');")->toContain('body: form,')->not->toContain('Content-Type')
        ->and($snippets['swift'])->toContain('URLSession.shared.upload(for: request, from: body)')
        ->and($snippets['kotlin'])->toContain('.addFormDataPart("file", "bank.pdf", file.asRequestBody("application/pdf".toMediaType()))')
        ->and($snippets['dart'])->toContain("..files.add(await http.MultipartFile.fromPath('file', 'bank.pdf'))")->toContain("..fields['note'] = 'It\\'s \"mine\"';");
});

test('a full URL and a query string are kept', function () {
    $snippets = (new RequestSnippets('GET', 'https://penniepal.com/converse/x/{id}?offset=4', null, true))->all();

    expect($snippets['http'])->toStartWith("GET /converse/x/{id}?offset=4 HTTP/1.1\nHost: penniepal.com")
        ->and($snippets['javascript'])->toContain('fetch(`https://penniepal.com/converse/x/${id}?offset=4`');
});
