<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $code }} - OrangBaik.id</title>
    <link rel="stylesheet" href="{{ asset('css/global.css') }}">
    <style>
        body {
            align-items: center;
            background: #f8fafc;
            box-sizing: border-box;
            color: #1e293b;
            display: flex;
            font-family: Arial, sans-serif;
            justify-content: center;
            margin: 0;
            min-height: 100vh;
            padding: 24px;
        }
        main {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, .05);
            max-width: 480px;
            padding: 40px 32px;
            text-align: center;
            width: 100%;
        }
        h1 { color: #0f172a; font-size: 24px; margin: 0 0 12px; }
        .code { color: var(--primary, #274E86); font-size: 14px; font-weight: 700; margin-bottom: 12px; }
        p { color: #64748b; font-size: 15px; line-height: 1.6; margin: 0 0 28px; }
        a {
            background: var(--primary, #274E86);
            border-radius: 8px;
            color: #fff;
            display: inline-block;
            font-size: 14px;
            font-weight: 600;
            padding: 12px 24px;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <main>
        <div class="code">Kode {{ $code }}</div>
        <h1>Maaf, ada kendala</h1>
        <p>{{ $message }}</p>
        <a href="{{ route('home') }}">Kembali ke Beranda</a>
    </main>
</body>
</html>
