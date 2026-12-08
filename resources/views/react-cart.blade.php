<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#f7f4ee">
    <title>Your bag — Midbrains Ecommerce</title>
    <meta name="description" content="Review the thoughtful essentials in your Auran shopping bag.">
    @viteReactRefresh
    @vite(['resources/js/react-app.jsx', 'resources/css/react-storefront.css'])
</head>
<body>
    <div id="auran-react-root"></div>
</body>
</html>
