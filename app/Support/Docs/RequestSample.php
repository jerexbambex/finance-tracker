<?php

namespace App\Support\Docs;

use League\CommonMark\Node\Block\AbstractBlock;

/**
 * An endpoint's request, shown in every language RequestSnippets knows.
 */
class RequestSample extends AbstractBlock
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly ?string $body,
        public readonly bool $authenticated,
        public readonly string $caption = '',
    ) {
        parent::__construct();
    }
}
