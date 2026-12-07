<?php
$pageTitle = $pageTitle ?? 'GarasiGo';
$appName = env('APP_NAME', 'GarasiGo');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= e($metaDescription ?? 'GarasiGo - Temukan mobil impianmu, langsung go. Dealer mobil campuran multi-merek, baru dan bekas.') ?>">
    <title><?= e($pageTitle) ?> | <?= e($appName) ?></title>
    <link rel="icon" type="image/png" href="/assets/images/garasigo-logo.png">
    <link rel="apple-touch-icon" href="/assets/images/garasigo-logo.png">
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
