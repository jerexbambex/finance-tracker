<?php

namespace App\Support\Docs;

use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerInterface;

/**
 * Gives every "### METHOD /path" endpoint a request sample in several
 * languages.
 *
 * - Each ```json request block in the endpoint becomes a sample with that body.
 * - An endpoint with no request block gets one sample with no body, placed
 *   before its first response (or at the end of the section).
 * - A ```request METHOD /path [caption] block, anywhere, is a sample for that
 *   request; its content, if any, is the body (JSON, or "name=value" lines
 *   for a multipart form). Use it outside endpoint sections, for a query
 *   string, or for a form upload. The path may be a full URL.
 * - An endpoint with a hand-written request in another language is left as
 *   written.
 */
class AttachRequestSamples
{
    /**
     * @param  \Closure(string, string): bool  $requiresAuth  method, path => whether the route needs a token
     */
    public function __construct(private \Closure $requiresAuth) {}

    public function __invoke(DocumentParsedEvent $event): void
    {
        foreach ($event->getDocument()->children() as $node) {
            if ($node instanceof FencedCode && ($node->getInfoWords()[0] ?? '') === 'request') {
                $this->explicit($node);
            }
        }

        $sections = $this->endpointSections($event->getDocument());

        foreach ($sections as [$method, $path, $nodes, $end]) {
            $this->attach($method, $path, $nodes, $end, $event->getDocument());
        }
    }

    private function explicit(FencedCode $fence): void
    {
        $words = $fence->getInfoWords();

        if (! preg_match('/^(GET|POST|PUT|PATCH|DELETE)$/', $words[1] ?? '') || ! str_contains($words[2] ?? '', '/')) {
            throw new \InvalidArgumentException('A request block needs a method and a path: ```request '.implode(' ', array_slice($words, 1)));
        }

        $path = $words[2];
        $route = str_starts_with($path, 'http') ? (string) parse_url($path, PHP_URL_PATH) : $path;

        $fence->replaceWith(new RequestSample(
            $words[1],
            $path,
            trim($fence->getLiteral()) === '' ? null : $fence->getLiteral(),
            ($this->requiresAuth)($words[1], strtok($route, '?')),
            trim(implode(' ', array_slice($words, 3))),
        ));
    }

    /**
     * @param  list<Node>  $nodes  the section's blocks after its heading
     */
    private function attach(string $method, string $path, array $nodes, ?Node $end, Document $document): void
    {
        $fences = array_values(array_filter($nodes, fn (Node $node) => $node instanceof FencedCode));
        $requests = array_filter($fences, fn (FencedCode $fence) => ($fence->getInfoWords()[1] ?? null) === 'request');

        foreach ($requests as $fence) {
            if (($fence->getInfoWords()[0] ?? '') !== 'json') {
                return;
            }
        }

        $authenticated = ($this->requiresAuth)($method, $path);
        $written = array_filter($nodes, fn (Node $node) => $node instanceof RequestSample);

        if ($requests === [] && $written === []) {
            $sample = new RequestSample($method, $path, null, $authenticated);
            $response = array_values(array_filter($fences, fn (FencedCode $fence) => ($fence->getInfoWords()[1] ?? null) === 'response'))[0] ?? null;

            match (true) {
                $response !== null => $response->insertBefore($sample),
                $end !== null => $end->insertBefore($sample),
                default => $document->appendChild($sample),
            };

            return;
        }

        foreach ($requests as $fence) {
            $caption = trim(implode(' ', array_slice($fence->getInfoWords(), 2)));
            $fence->replaceWith(new RequestSample($method, $path, $fence->getLiteral(), $authenticated, $caption));
        }
    }

    /**
     * @return list<array{0: string, 1: string, 2: list<Node>, 3: ?Node}> method, path, blocks, the heading that ends it
     */
    private function endpointSections(Document $document): array
    {
        $sections = [];
        $current = null;

        foreach ($document->children() as $node) {
            if ($node instanceof Heading && $node->getLevel() <= 3) {
                if ($current !== null) {
                    $current[3] = $node;
                    $sections[] = $current;
                    $current = null;
                }

                if ($node->getLevel() === 3 && preg_match('#^(GET|POST|PUT|PATCH|DELETE)\s+(/\S*)$#', self::text($node), $match)) {
                    $current = [$match[1], $match[2], [], null];
                }

                continue;
            }

            if ($current !== null) {
                $current[2][] = $node;
            }
        }

        if ($current !== null) {
            $sections[] = $current;
        }

        return $sections;
    }

    private static function text(Node $node): string
    {
        $text = '';

        foreach ($node->iterator() as $child) {
            if ($child instanceof StringContainerInterface) {
                $text .= $child->getLiteral();
            }
        }

        return trim($text);
    }
}
