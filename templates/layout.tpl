<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{block name="title"}Blogy{/block}</title>
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="stylesheet" href="/css/app.css?v={$cssModifiedAt}">
</head>
<body>
<header class="header">
    <div class="header__inner container">
        <a class="header__logo" href="{home_url}">Blogy.</a>
    </div>
</header>
<main class="container">
    {block name="content"}{/block}
</main>
<footer class="footer">
    <p class="footer__text container">Copyright &copy;{$smarty.now|date_format:"%Y"}. All Rights Reserved.</p>
</footer>
</body>
</html>
