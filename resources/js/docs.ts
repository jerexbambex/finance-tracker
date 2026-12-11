// Syntax highlighting for the API reference (/docs/api). Only the languages
// the docs use are bundled, to keep the page light.
import hljs from 'highlight.js/lib/core';
import bash from 'highlight.js/lib/languages/bash';
import dart from 'highlight.js/lib/languages/dart';
import http from 'highlight.js/lib/languages/http';
import javascript from 'highlight.js/lib/languages/javascript';
import json from 'highlight.js/lib/languages/json';
import kotlin from 'highlight.js/lib/languages/kotlin';
import swift from 'highlight.js/lib/languages/swift';

hljs.registerLanguage('bash', bash);
hljs.registerLanguage('dart', dart);
hljs.registerLanguage('http', http);
hljs.registerLanguage('javascript', javascript);
hljs.registerLanguage('json', json);
hljs.registerLanguage('kotlin', kotlin);
hljs.registerLanguage('swift', swift);

document
    .querySelectorAll<HTMLElement>('article pre > code[class*="language-"]')
    .forEach((code) => {
        const language = [...code.classList]
            .find((name) => name.startsWith('language-'))
            ?.slice('language-'.length);

        if (language && hljs.getLanguage(language)) {
            hljs.highlightElement(code);
        }
    });
