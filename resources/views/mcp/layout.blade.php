<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title', 'AI Job Hunter')</title>
    <style>
        :root { color-scheme: light dark; font: 16px/1.5 system-ui, sans-serif; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #0b1220; color: #e5edf6; }
        main { box-sizing: border-box; width: min(92vw, 460px); padding: 32px; border: 1px solid #29364c; border-radius: 16px; background: #131e30; }
        h1 { font-size: 24px; margin-top: 0; }
        p, li { color: #c1cddd; }
        label { display: block; margin: 18px 0 6px; }
        input { box-sizing: border-box; width: 100%; padding: 12px; border: 1px solid #53647d; border-radius: 8px; background: #0b1220; color: inherit; font: inherit; }
        button { width: 100%; margin-top: 18px; padding: 12px; border: 0; border-radius: 8px; background: #40d6b0; color: #081910; font: inherit; font-weight: 600; cursor: pointer; }
        button.secondary { background: #29364c; color: #e5edf6; }
        .error { color: #ffb5b5; }
        small { overflow-wrap: anywhere; }
    </style>
</head>
<body>
    <main>@yield('content')</main>
</body>
</html>