<?php
// This page is a local UI prototype, NOT Laravel or a SAP connection.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/demo/data/working_capital_weekly_budget.json') { header('Content-Type: application/json; charset=utf-8'); readfile(__DIR__.'/../data/working_capital_weekly_budget.json'); return; }
if ($path === '/demo/data/scenarios.json') { header('Content-Type: application/json; charset=utf-8'); readfile(__DIR__.'/../data/scenarios.json'); return; }
if (str_starts_with($path,'/assets/ui/')) { $basename=basename($path);$file=__DIR__.'/../../assets/ui/'.$basename; if(is_file($file)){header('Content-Type: image/png');readfile($file);return;}}
if ($path === '/app.js') { header('Content-Type: application/javascript; charset=utf-8');readfile(__DIR__.'/app.js');return; }
if ($path === '/style.css') { header('Content-Type: text/css; charset=utf-8');readfile(__DIR__.'/style.css');return; }
header('Content-Type: text/html; charset=utf-8'); readfile(__DIR__.'/index.html');
