<?php
declare(strict_types=1);
/**
 * Default production (xxx) error page (e.g, `404`, `500` etc..).
 *
 * This file serves as a fallback when no custom 4xx error template exists in:
 *   - /resources/Views/
 *   - /app/Modules/<module>/resources/Views/
 *
 * > It is recommended to create your own template, as modifying this file 
 * > may be overwritten in future updates.
 */
$title ??= 'Unknown Error';
$description ??= $message ?? 'Unknown error occurred.';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" type="image/png" href="./favicon.png">
    <title><?= htmlspecialchars($title, ENT_QUOTES);?></title>
    <style>
        <?= preg_replace(
            '#[\r\n\t ]+#', 
            ' ', 
            file_get_contents(__DIR__ . '/css/debug.css')
        ); ?>
    </style>
</head>
<body id="e_all">
    <div class="container text-center main-container">
        <h1 class="headline"><?= $status ?? 500;?></h1>
        <p class="entry"><?= $description;?></p>
    </div>
    <div class="footer">
        <div class="container">
            <p>
                Displayed at <?= date('H:i:sA'); ?>
            </p>
        </div>
    </div>
</body>
</html>