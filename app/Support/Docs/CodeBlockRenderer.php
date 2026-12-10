<?php

namespace App\Support\Docs;

use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Renderer\Block\FencedCodeRenderer;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * Renders a fenced code block inside a labelled frame, so a reader can tell
 * what they send from what they get back.
 *
 * The info string is "<language> <role> [status] [caption…]":
 *
 *     ```json request
 *     ```json response 201
 *     ```json response 200 Two-factor required
 *     ```json object
 *     ```bash request
 *
 * Roles: request (what the app sends), response (what the API answers),
 * object (the shape of a resource, as it appears inside responses).
 */
class CodeBlockRenderer implements NodeRendererInterface
{
    public const ROLES = ['request', 'response', 'object'];

    private FencedCodeRenderer $inner;

    public function __construct()
    {
        $this->inner = new FencedCodeRenderer;
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        FencedCode::assertInstanceOf($node);

        $words = $node->getInfoWords();
        $language = ($words[0] ?? '') ?: 'text';
        $role = in_array($words[1] ?? null, self::ROLES, true) ? $words[1] : null;
        $rest = array_slice($words, $role ? 2 : 1);
        $status = $role === 'response' && preg_match('/^[1-5]\d\d$/', $rest[0] ?? '') ? array_shift($rest) : null;
        $caption = trim(implode(' ', $rest));

        $label = match ($role) {
            'request' => $language === 'json' ? 'Request body' : 'Request',
            'response' => 'Response',
            'object' => 'Object',
            default => null,
        };

        $head = ($label ? '<span class="code-role">'.$label.'</span>' : '')
            .($status ? '<span class="code-status code-status-'.$status[0].'xx">'.$status.'</span>' : '')
            .($caption !== '' ? '<span class="code-caption">'.e($caption).'</span>' : '')
            .'<span class="code-lang">'.e($language).'</span>';

        $class = 'code'.($role ? ' code-'.$role : '');

        return '<div class="'.$class.'"><div class="code-head">'.$head.'</div>'.$this->inner->render($node, $childRenderer).'</div>'."\n";
    }
}
