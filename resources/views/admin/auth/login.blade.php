<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Sign In | Auran Jewellery</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/admin/admin.css') }}">
</head>
<body class="login-body">
    <div class="login-decoration decoration-one"></div><div class="login-decoration decoration-two"></div>
    <main class="login-card">
        <a class="login-brand" href="/"><span class="brand-mark">A</span><span><strong>AURAN</strong><small>JEWELLERY</small></span></a>
        <div class="login-kicker">ADMINISTRATION PORTAL</div>
        <h1>Welcome back.</h1>
        <p class="login-subtitle">Sign in to manage your jewellery store.</p>
        @if ($errors->any())
            <div class="alert-error">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('admin.login.submit') }}">
            @csrf
            <label for="email">Email address</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="admin@auran.com" autocomplete="username" required autofocus>
            <label for="password">Password</label>
            <input id="password" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" required>
            <label class="remember-row"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
            <button class="login-submit" type="submit">Sign in to dashboard <span>→</span></button>
        </form>
        <div class="login-footnote">Authorised personnel only · Auran Jewellery</div>
    </main>
</body>
</html>
