<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · {{ config('app.name') }} API</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|jetbrains-mono:400,500" rel="stylesheet">
    <script>
        // Before paint, so a dark-mode reader never sees a white flash.
        document.documentElement.dataset.theme = localStorage.getItem('docs-theme')
            ?? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    </script>
    <style>
        :root {
            --bg: #ffffff; --bg-soft: #f7f8f9; --text: #0f1419; --muted: #5b6672; --faint: #8a949e;
            --border: #e6e8eb; --primary: oklch(0.58 0.17 160); --primary-soft: oklch(0.58 0.17 160 / 0.09);
            --code-bg: #0d1117; --code-text: #e6edf3; --code-head: #161b22; --inline-code: #f0f2f4;
            --get: #0f8a5f; --post: #2563eb; --put: #b45309; --delete: #dc2626;
            --note: oklch(0.58 0.17 160 / 0.08); --warning: #fef6e7; --warning-border: #f0b429;
            --header-h: 64px; --sidebar-w: 272px; --toc-w: 232px;
        }
        [data-theme="dark"] {
            --bg: #0b0e11; --bg-soft: #12161b; --text: #e8ecef; --muted: #9aa4ae; --faint: #6b7580;
            --border: #20262d; --primary: oklch(0.72 0.18 160); --primary-soft: oklch(0.72 0.18 160 / 0.12);
            --code-bg: #0d1117; --code-head: #151a21; --inline-code: #1a2027;
            --get: #34d399; --post: #60a5fa; --put: #fbbf24; --delete: #f87171;
            --note: oklch(0.72 0.18 160 / 0.08); --warning: #2a2210; --warning-border: #b7791f;
        }
        * { box-sizing: border-box; }
        html { scroll-padding-top: calc(var(--header-h) + 24px); }
        body { margin: 0; background: var(--bg); color: var(--text); font: 15px/1.7 Inter, ui-sans-serif, system-ui, sans-serif; -webkit-font-smoothing: antialiased; }
        a { color: inherit; text-decoration: none; }
        code, pre { font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, monospace; }
        .skip { position: absolute; left: -9999px; } .skip:focus { left: 16px; top: 12px; z-index: 100; background: var(--bg); padding: 8px 12px; border-radius: 8px; }

        /* Header */
        header { position: sticky; top: 0; z-index: 40; height: var(--header-h); display: flex; align-items: center; gap: 16px; padding: 0 24px;
                 background: color-mix(in srgb, var(--bg) 85%, transparent); backdrop-filter: blur(12px); border-bottom: 1px solid var(--border); }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 600; letter-spacing: -0.01em; }
        .brand img { width: 28px; height: 28px; }
        .brand .divider { width: 1px; height: 20px; background: var(--border); }
        .brand .product { color: var(--muted); font-weight: 500; }
        .version { font: 500 12px/1 'JetBrains Mono', monospace; padding: 5px 8px; border: 1px solid var(--border); border-radius: 999px; color: var(--muted); }
        .search-trigger { margin-left: auto; display: flex; align-items: center; gap: 10px; width: 280px; height: 38px; padding: 0 10px 0 12px; border: 1px solid var(--border);
                          border-radius: 10px; background: var(--bg-soft); color: var(--faint); font: inherit; font-size: 14px; cursor: pointer; }
        .search-trigger kbd, .kbd { margin-left: auto; font: 500 11px/1 Inter, sans-serif; padding: 4px 6px; border: 1px solid var(--border); border-radius: 6px; background: var(--bg); color: var(--muted); }
        .icon-btn { display: grid; place-items: center; width: 38px; height: 38px; border: 1px solid var(--border); border-radius: 10px; background: transparent; color: var(--muted); cursor: pointer; }
        .icon-btn:hover, .search-trigger:hover { border-color: color-mix(in srgb, var(--primary) 40%, var(--border)); color: var(--text); }
        .app-link { font-size: 14px; font-weight: 500; padding: 8px 14px; border-radius: 10px; background: var(--primary); color: #fff; }
        .menu-btn { display: none; }

        /* Layout */
        .shell { max-width: 1440px; margin: 0 auto; display: grid; grid-template-columns: var(--sidebar-w) minmax(0, 1fr) var(--toc-w); }
        aside.sidebar { position: sticky; top: var(--header-h); height: calc(100vh - var(--header-h)); overflow-y: auto; padding: 28px 16px 40px 24px; border-right: 1px solid var(--border); }
        .nav-group { margin-bottom: 24px; }
        .nav-group h4 { margin: 0 0 8px; padding-left: 12px; font-size: 12px; font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase; color: var(--faint); }
        .nav-group a { position: relative; display: block; padding: 6px 12px; border-radius: 8px; font-size: 14px; color: var(--muted); }
        .nav-group a:hover { color: var(--text); background: var(--bg-soft); }
        .nav-group a[aria-current="page"] { color: var(--primary); background: var(--primary-soft); font-weight: 500; }
        .nav-group a[aria-current="page"]::before { content: ''; position: absolute; left: 0; top: 8px; bottom: 8px; width: 2px; border-radius: 2px; background: var(--primary); }

        main { min-width: 0; padding: 48px 56px 96px; }
        article { max-width: 768px; margin: 0 auto; }
        .eyebrow { font-size: 13px; font-weight: 600; color: var(--primary); margin-bottom: 8px; }
        article h1 { margin: 0 0 24px; font-size: 36px; line-height: 1.2; font-weight: 700; letter-spacing: -0.025em; }
        article h2 { margin: 56px 0 16px; padding-top: 8px; font-size: 24px; line-height: 1.3; font-weight: 650; letter-spacing: -0.015em; }
        article h3 { margin: 36px 0 12px; font-size: 18px; font-weight: 600; letter-spacing: -0.01em; }
        article h2, article h3 { position: relative; }
        .anchor { position: absolute; left: -22px; color: var(--faint); opacity: 0; font-weight: 400; }
        h2:hover .anchor, h3:hover .anchor { opacity: 1; }
        article p, article li { color: color-mix(in srgb, var(--text) 86%, var(--muted)); }
        article a:not(.anchor) { color: var(--primary); font-weight: 500; text-decoration: underline; text-decoration-color: color-mix(in srgb, var(--primary) 35%, transparent); text-underline-offset: 3px; }
        article ul, article ol { padding-left: 22px; } article li { margin: 4px 0; }
        article :not(pre) > code { font-size: 0.86em; padding: 2px 6px; border-radius: 6px; background: var(--inline-code); border: 1px solid var(--border); }
        article hr { border: 0; border-top: 1px solid var(--border); margin: 40px 0; }

        /* Endpoints */
        h3.endpoint { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 44px; padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px; background: var(--bg-soft); }
        h3.endpoint .anchor { left: -22px; }
        .endpoint-path { font: 500 15px/1.4 'JetBrains Mono', monospace; }
        .method { font: 600 11px/1 'JetBrains Mono', monospace; letter-spacing: 0.04em; padding: 5px 7px; border-radius: 6px; color: #fff; }
        .method-GET { background: var(--get); } .method-POST { background: var(--post); }
        .method-PUT, .method-PATCH { background: var(--put); } .method-DELETE { background: var(--delete); }
        [data-theme="dark"] .method { color: #0b0e11; }

        /* Code */
        .code { margin: 20px 0; border-radius: 12px; overflow: hidden; border: 1px solid #1f2630; background: var(--code-bg); }
        .code-head { display: flex; align-items: center; gap: 8px; min-height: 40px; padding: 0 8px 0 14px; background: var(--code-head); border-bottom: 1px solid #222a35; }
        .code-lang { margin-left: auto; font: 500 12px/1 'JetBrains Mono', monospace; color: #8b98a5; text-transform: lowercase; }
        .code-role { display: inline-flex; align-items: center; gap: 7px; font: 600 12px/1 Inter, sans-serif; letter-spacing: 0.02em; color: #c9d1d9; }
        .code-role::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: #8b98a5; }
        .code-caption { font: 500 12px/1 Inter, sans-serif; color: #8b98a5; }
        .code-status { font: 600 11px/1 'JetBrains Mono', monospace; padding: 4px 6px; border-radius: 5px; background: #1f2630; color: #c9d1d9; }
        .code-status-2xx { background: rgb(52 211 153 / 0.14); color: #34d399; }
        .code-status-4xx, .code-status-5xx { background: rgb(248 113 113 / 0.14); color: #f87171; }
        /* Request = what the app sends (blue); response = what comes back (green). */
        .code-request { border-left: 3px solid #60a5fa; } .code-request .code-role { color: #93c5fd; } .code-request .code-role::before { background: #60a5fa; }
        .code-response { border-left: 3px solid #34d399; } .code-response .code-role { color: #6ee7b7; } .code-response .code-role::before { background: #34d399; }
        .code-object { border-left: 3px solid #a78bfa; } .code-object .code-role { color: #c4b5fd; } .code-object .code-role::before { background: #a78bfa; }
        /* Language tabs on generated request samples. */
        .code-sample .code-head .copy { margin-left: auto; }
        .code-tabs { display: flex; gap: 2px; padding: 6px 8px 0; overflow-x: auto; background: var(--code-head); border-bottom: 1px solid #222a35; scrollbar-width: none; }
        .code-tab { flex: none; font: 500 12px/1 Inter, sans-serif; color: #8b98a5; background: transparent; border: 0; border-bottom: 2px solid transparent; padding: 8px 10px 9px; cursor: pointer; }
        .code-tab:hover { color: #e6edf3; }
        .code-tab[aria-selected="true"] { color: #e6edf3; border-bottom-color: #60a5fa; }
        .code-tab:focus-visible { outline: 2px solid #60a5fa; outline-offset: -2px; border-radius: 4px; }
        .copy { font: 500 12px/1 Inter, sans-serif; color: #8b98a5; background: transparent; border: 1px solid #2a3340; border-radius: 6px; padding: 6px 9px; cursor: pointer; }
        .copy:hover { color: #e6edf3; border-color: #3a4656; }
        pre { margin: 0; padding: 16px 18px; overflow-x: auto; color: var(--code-text); font-size: 13px; line-height: 1.7; }
        pre .k { color: #7ee787; } pre .s { color: #a5d6ff; } pre .n { color: #ffa657; } pre .b { color: #ff7b72; }

        /* Tables & callouts */
        .table-wrap { margin: 20px 0; overflow-x: auto; border: 1px solid var(--border); border-radius: 12px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th { text-align: left; font-weight: 600; font-size: 13px; color: var(--muted); background: var(--bg-soft); }
        th, td { padding: 10px 14px; border-bottom: 1px solid var(--border); vertical-align: top; }
        tr:last-child td { border-bottom: 0; }
        td code { white-space: nowrap; }
        blockquote { margin: 20px 0; padding: 14px 18px; border-radius: 12px; border: 1px solid var(--border); border-left: 3px solid var(--faint); background: var(--bg-soft); }
        blockquote p { margin: 0; }
        .callout-Note, .callout-Tip { background: var(--note); border-color: color-mix(in srgb, var(--primary) 25%, var(--border)); border-left-color: var(--primary); }
        .callout-Warning { background: var(--warning); border-color: color-mix(in srgb, var(--warning-border) 35%, var(--border)); border-left-color: var(--warning-border); }
        .callout strong:first-child { display: block; margin-bottom: 4px; }

        /* Prev / next */
        .pager { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 64px; padding-top: 32px; border-top: 1px solid var(--border); }
        .pager a { display: block; padding: 16px 18px; border: 1px solid var(--border); border-radius: 12px; }
        .pager a:hover { border-color: var(--primary); }
        .pager small { display: block; font-size: 12px; color: var(--faint); margin-bottom: 2px; }
        .pager .next { grid-column: 2; text-align: right; }
        .pager strong { font-weight: 600; }

        /* On this page */
        aside.toc { position: sticky; top: var(--header-h); height: calc(100vh - var(--header-h)); overflow-y: auto; padding: 48px 24px 40px 8px; }
        aside.toc h4 { margin: 0 0 12px; font-size: 13px; font-weight: 600; }
        aside.toc a { display: block; padding: 4px 0 4px 12px; border-left: 1px solid var(--border); font-size: 13px; line-height: 1.5; color: var(--muted); }
        aside.toc a.l3 { padding-left: 24px; font-size: 12.5px; }
        aside.toc a:hover { color: var(--text); }
        aside.toc a.active { color: var(--primary); border-left-color: var(--primary); }

        /* Search */
        dialog.search { width: min(640px, calc(100vw - 32px)); margin-top: 12vh; padding: 0; border: 1px solid var(--border); border-radius: 16px; background: var(--bg); color: var(--text); box-shadow: 0 24px 64px rgb(0 0 0 / 0.25); }
        dialog.search::backdrop { background: rgb(8 10 12 / 0.45); backdrop-filter: blur(2px); }
        .search-input { display: flex; align-items: center; gap: 10px; padding: 0 16px; border-bottom: 1px solid var(--border); }
        .search-input input { flex: 1; height: 56px; border: 0; outline: 0; background: transparent; color: var(--text); font: inherit; font-size: 16px; }
        .results { max-height: 52vh; overflow-y: auto; padding: 8px; margin: 0; list-style: none; }
        .results a { display: block; padding: 10px 12px; border-radius: 10px; }
        .results a small { display: block; font-size: 12px; color: var(--faint); }
        .results a[aria-selected="true"] { background: var(--primary-soft); }
        .results a[aria-selected="true"] span { color: var(--primary); }
        .results .empty { padding: 24px; text-align: center; color: var(--faint); }

        /* Responsive */
        @media (max-width: 1279px) { .shell { grid-template-columns: var(--sidebar-w) minmax(0, 1fr); } aside.toc { display: none; } }
        @media (max-width: 1023px) {
            .shell { grid-template-columns: minmax(0, 1fr); }
            .menu-btn { display: grid; }
            aside.sidebar { position: fixed; z-index: 50; top: var(--header-h); left: 0; width: 300px; background: var(--bg); transform: translateX(-100%); transition: transform .2s ease; box-shadow: 0 0 40px rgb(0 0 0 / 0.15); }
            body.nav-open aside.sidebar { transform: none; }
            body.nav-open::after { content: ''; position: fixed; inset: var(--header-h) 0 0; z-index: 45; background: rgb(8 10 12 / 0.4); }
            main { padding: 32px 20px 80px; }
            .search-trigger { width: auto; } .search-trigger .label, .search-trigger kbd, .app-link, .brand .product, .brand .divider { display: none; }
            .anchor { display: none; }
        }
    </style>
</head>
<body>
<a class="skip" href="#content">Skip to content</a>

<header>
    <button class="icon-btn menu-btn" type="button" aria-label="Menu" aria-expanded="false" data-menu>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
    <a class="brand" href="{{ route('docs.api') }}">
        <img src="/favicon.svg" alt="">
        <span>{{ config('app.name') }}</span>
        <span class="divider"></span>
        <span class="product">API reference</span>
    </a>
    <span class="version">v1</span>

    <button class="search-trigger" type="button" data-search-open>
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <span class="label">Search docs</span>
        <kbd>⌘K</kbd>
    </button>
    <button class="icon-btn" type="button" aria-label="Toggle dark mode" data-theme-toggle>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
    </button>
    <a class="app-link" href="{{ url('/') }}">Open app</a>
</header>

<div class="shell">
    <aside class="sidebar" aria-label="Documentation">
        @foreach ($nav as $group => $pages)
            <div class="nav-group">
                <h4>{{ $group }}</h4>
                @foreach ($pages as $slug => $label)
                    <a href="{{ route('docs.api', $slug) }}" @if ($slug === $page) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </div>
        @endforeach
    </aside>

    <main id="content">
        <article>
            <div class="eyebrow">{{ $section }}</div>
            <h1>{{ $title }}</h1>
            {!! $content['html'] !!}

            <nav class="pager" aria-label="Pages">
                @if ($previous)
                    <a href="{{ route('docs.api', $previous['slug']) }}"><small>Previous</small><strong>← {{ $previous['title'] }}</strong></a>
                @endif
                @if ($next)
                    <a class="next" href="{{ route('docs.api', $next['slug']) }}"><small>Next</small><strong>{{ $next['title'] }} →</strong></a>
                @endif
            </nav>
        </article>
    </main>

    <aside class="toc" aria-label="On this page">
        @if (count($content['toc']))
            <h4>On this page</h4>
            @foreach ($content['toc'] as $heading)
                <a class="l{{ $heading['level'] }}" href="#{{ $heading['id'] }}" data-toc="{{ $heading['id'] }}">{{ $heading['text'] }}</a>
            @endforeach
        @endif
    </aside>
</div>

<dialog class="search" aria-label="Search documentation">
    <div class="search-input">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <input type="search" placeholder="Search endpoints and guides…" autocomplete="off" aria-label="Search">
        <span class="kbd">esc</span>
    </div>
    <ul class="results" role="listbox"></ul>
</dialog>

<script>
    const index = @json($searchIndex);

    // Code blocks come labelled from the server (request, response, object);
    // add light JSON highlighting and a copy button.
    const highlightJson = (code) => {
        code.innerHTML = code.innerHTML
            .replace(/("(?:[^"\\\n]|\\.)*")(\s*:)/g, '<span class="k">$1</span>$2')
            .replace(/(:\s*)("(?:[^"\\\n]|\\.)*")/g, '$1<span class="s">$2</span>')
            .replace(/(:\s*)(-?\d+(?:\.\d+)?)(?=\s*[,\n}\]]|$)/g, '$1<span class="n">$2</span>')
            .replace(/(:\s*)(true|false|null)\b/g, '$1<span class="b">$2</span>');
    };
    document.querySelectorAll('article .code').forEach((wrap) => {
        const code = wrap.querySelector('pre > code');
        if (!code) return;
        if (/\blanguage-json\b/.test(code.className)) highlightJson(code);
        const copy = document.createElement('button');
        copy.className = 'copy';
        copy.type = 'button';
        copy.textContent = 'Copy';
        wrap.querySelector('.code-head').appendChild(copy);
        copy.addEventListener('click', async () => {
            // A request sample copies the language on show.
            await navigator.clipboard.writeText(wrap.querySelector('pre:not([hidden]) > code').innerText);
            copy.textContent = 'Copied';
            setTimeout(() => (copy.textContent = 'Copy'), 1500);
        });
    });

    // Request samples: one tab per language. Picking a language switches
    // every sample on the page and is remembered on the next visit.
    const samples = [...document.querySelectorAll('article .code-sample')];
    const showLanguage = (lang) => {
        samples.forEach((sample) => {
            if (!sample.querySelector(`pre[data-lang="${lang}"]`)) return;
            sample.querySelectorAll('pre[data-lang]').forEach((pre) => (pre.hidden = pre.dataset.lang !== lang));
            sample.querySelectorAll('.code-tab').forEach((tab) => {
                tab.setAttribute('aria-selected', tab.dataset.lang === lang);
                tab.tabIndex = tab.dataset.lang === lang ? 0 : -1;
            });
        });
    };
    samples.forEach((sample) => {
        const tabs = [...sample.querySelectorAll('.code-tab')];
        tabs.forEach((tab, i) => {
            tab.addEventListener('click', () => {
                // Keep the clicked sample where it is while samples above it change height.
                const top = sample.getBoundingClientRect().top;
                showLanguage(tab.dataset.lang);
                localStorage.setItem('docs-language', tab.dataset.lang);
                scrollBy(0, sample.getBoundingClientRect().top - top);
            });
            tab.addEventListener('keydown', (event) => {
                if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
                const next = tabs[(i + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
                next.click();
                next.focus();
            });
        });
        sample.querySelectorAll('code.language-http').forEach((code) => {
            const at = code.innerHTML.indexOf('\n\n');
            if (at === -1) return;
            const body = document.createElement('code');
            body.innerHTML = code.innerHTML.slice(at);
            highlightJson(body);
            code.innerHTML = code.innerHTML.slice(0, at) + body.innerHTML;
        });
    });
    showLanguage(localStorage.getItem('docs-language') ?? 'http');

    // Tables scroll sideways on phones instead of squashing.
    document.querySelectorAll('article table').forEach((table) => {
        const wrap = document.createElement('div');
        wrap.className = 'table-wrap';
        table.replaceWith(wrap);
        wrap.appendChild(table);
    });

    // Theme toggle.
    document.querySelector('[data-theme-toggle]').addEventListener('click', () => {
        const theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = theme;
        localStorage.setItem('docs-theme', theme);
    });

    // Mobile drawer.
    const menu = document.querySelector('[data-menu]');
    menu.addEventListener('click', () => {
        const open = document.body.classList.toggle('nav-open');
        menu.setAttribute('aria-expanded', open);
    });

    // Tapping outside the open drawer closes it.
    document.addEventListener('click', (event) => {
        if (document.body.classList.contains('nav-open') && !event.target.closest('aside.sidebar, [data-menu]')) {
            document.body.classList.remove('nav-open');
            menu.setAttribute('aria-expanded', false);
        }
    });

    // "On this page": highlight the section being read.
    const tocLinks = [...document.querySelectorAll('[data-toc]')];
    const headings = tocLinks.map((link) => document.getElementById(link.dataset.toc)).filter(Boolean);
    const markActive = () => {
        let current = headings[0];
        for (const heading of headings) {
            if (heading.getBoundingClientRect().top < 120) current = heading;
        }
        tocLinks.forEach((link) => link.classList.toggle('active', current && link.dataset.toc === current.id));
    };
    addEventListener('scroll', markActive, { passive: true });
    markActive();

    // Search (⌘K / Ctrl+K or /).
    const dialog = document.querySelector('dialog.search');
    const input = dialog.querySelector('input');
    const list = dialog.querySelector('.results');
    let selected = 0;
    const escape = (text) => text.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
    const render = () => {
        const terms = input.value.toLowerCase().split(/\s+/).filter(Boolean);
        const matches = index.filter((item) => terms.every((term) => `${item.title} ${item.page}`.toLowerCase().includes(term))).slice(0, 30);
        selected = Math.min(selected, Math.max(matches.length - 1, 0));
        list.innerHTML = matches.length
            ? matches.map((item, i) => `<li><a href="${item.url}" aria-selected="${i === selected}"><small>${escape(item.section)} › ${escape(item.page)}</small><span>${escape(item.title)}</span></a></li>`).join('')
            : '<li class="empty">No results</li>';
    };
    const openSearch = () => { input.value = ''; selected = 0; render(); dialog.showModal(); input.focus(); };
    document.querySelector('[data-search-open]').addEventListener('click', openSearch);
    addEventListener('keydown', (event) => {
        if ((event.key === 'k' && (event.metaKey || event.ctrlKey)) || (event.key === '/' && !dialog.open && document.activeElement.tagName !== 'INPUT')) {
            event.preventDefault();
            openSearch();
        }
    });
    input.addEventListener('input', () => { selected = 0; render(); });
    input.addEventListener('keydown', (event) => {
        const links = list.querySelectorAll('a');
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            selected = (selected + (event.key === 'ArrowDown' ? 1 : -1) + links.length) % Math.max(links.length, 1);
            links.forEach((link, i) => link.setAttribute('aria-selected', i === selected));
            links[selected]?.scrollIntoView({ block: 'nearest' });
        } else if (event.key === 'Enter' && links[selected]) {
            location.href = links[selected].href;
            dialog.close();
        }
    });
    dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
</script>
</body>
</html>
