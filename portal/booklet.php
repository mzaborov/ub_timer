<?php
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/home_data.php';
require __DIR__ . '/inc/org_booklet.php';

header('X-Robots-Tag: noindex, nofollow');

if (!org_booklet_allowed($db)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Печатные документы доступны только организатору.';
    exit;
}

$eventId = (int)($_GET['event'] ?? 0);
$docId = (string)($_GET['doc'] ?? '');
if (org_booklet_doc($docId) === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Документ не найден.';
    exit;
}

org_booklet_output($db, $eventId, $docId);
