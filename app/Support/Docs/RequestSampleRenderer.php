<?php

namespace App\Support\Docs;

use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * Renders a RequestSample as one request frame with a tab per language.
 * Every language is in the HTML; the page script only switches which one
 * shows, so the first tab works without JavaScript.
 */
class RequestSampleRenderer implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        RequestSample::assertInstanceOf($node);

        $snippets = (new RequestSnippets($node->method, $node->path, $node->body, $node->authenticated))->all();
        $default = array_key_first(RequestSnippets::LANGUAGES);

        $tabs = '';
        $panes = '';

        foreach (RequestSnippets::LANGUAGES as $language => $label) {
            $selected = $language === $default;
            $tabs .= '<button type="button" role="tab" class="code-tab" data-lang="'.$language.'" aria-selected="'.($selected ? 'true' : 'false').'">'.$label.'</button>';
            $panes .= '<pre data-lang="'.$language.'"'.($selected ? '' : ' hidden').'><code class="language-'.RequestSnippets::HIGHLIGHT[$language].'">'.e($snippets[$language]).'</code></pre>';
        }

        $head = '<span class="code-role">'.'Request'.'</span>'
            .($node->caption !== '' ? '<span class="code-caption">'.e($node->caption).'</span>' : '');

        return '<div class="code code-request code-sample">'
            .'<div class="code-head">'.$head.'</div>'
            .'<div class="code-tabs" role="tablist" aria-label="Language">'.$tabs.'</div>'
            .$panes
            .'</div>'."\n";
    }
}
