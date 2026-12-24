<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex,nofollow" />
    <meta name="theme-color" content="#070608" />
    <link href="https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@500;600;700&amp;display=swap" rel="stylesheet" />
    <title>@yield('title') | Tech Computer</title>
    <style>
        :root { color-scheme: dark; font-family: 'Chakra Petch', system-ui, sans-serif; background: #070608; color: #EAF2FF; }
        body { margin: 0; }
        header { padding: 20px max(24px, 5vw); border-bottom: 2px solid #E30613; background: #100c10; }
        header img { width: 154px; height: auto; }
        main { max-width: 800px; margin: auto; padding: 80px 24px; min-height: 50vh; }
        .code { color: #ff4b55; font-weight: 700; letter-spacing: .15em; }
        h1 { font-size: clamp(28px, 5vw, 48px); }
        p { line-height: 1.6; }
        a { color: inherit; }
        .action { display: inline-block; margin-top: 24px; padding: 16px 24px; background: #E30613; color: white; font-weight: 700; text-decoration: none; clip-path: polygon(10px 0,100% 0,100% calc(100% - 10px),calc(100% - 10px) 100%,0 100%,0 10px); }
        a:focus-visible { outline: 3px solid white; outline-offset: 4px; }
    </style>
</head>
<body>
    <header><a href="/" aria-label="Tech Computer, inicio"><img src="/img/ats-computer-308.webp" width="308" height="121" alt="Tech Computer" /></a></header>
    <main>
        <p class="code">@yield('code')</p>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a class="action" href="/">Volver al inicio</a>
    </main>
</body>
</html>
