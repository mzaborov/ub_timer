<?php
declare(strict_types=1);

/**
 * Печатные документы мероприятия: QR-лист, полный банк, комплекты
 * для судей, игроков и арбитра. Сборка PDF через mPDF.
 */

const ORG_BOOKLET_BANK_URL = 'https://timer.zaborov.ru/situations-bank.html?from=portal';

function org_booklet_docs(): array
{
    return [
        'qr' => [
            'title' => 'QR-код на банк ситуаций',
            'short' => 'QR-лист',
            'copies' => '1 лист',
            'booklet' => false,
        ],
        'bank' => [
            'title' => 'Полный банк ситуаций',
            'short' => 'Полный банк',
            'copies' => '1 копия',
            'booklet' => false,
        ],
        'judges' => [
            'title' => 'Комплект для судей',
            'short' => 'Судьи',
            'copies' => '9 копий',
            'booklet' => true,
        ],
        'players' => [
            'title' => 'Комплект для игроков',
            'short' => 'Игроки',
            'copies' => '2 копии',
            'booklet' => false,
        ],
        'arbiter' => [
            'title' => 'Комплект для арбитра',
            'short' => 'Арбитр',
            'copies' => '1 копия',
            'booklet' => true,
        ],
    ];
}

function org_booklet_doc(string $id): ?array
{
    $docs = org_booklet_docs();
    return $docs[$id] ?? null;
}

function org_booklet_allowed(mysqli $db): bool
{
    $pid = current_person_id();
    if (!$pid) {
        return false;
    }
    $roles = stream_roles($db, $pid);
    if (!$roles || !can_enter_org($roles)) {
        return false;
    }
    return restore_org_session(true);
}

function org_booklet_event(mysqli $db, int $eventId): ?array
{
    if ($eventId <= 0) {
        return null;
    }
    $st = $db->prepare(
        'SELECT id, slug, title, event_type, starts_on, ends_on, status, logo_path
         FROM events WHERE id = ? LIMIT 1'
    );
    $st->bind_param('i', $eventId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ?: null;
}

function org_booklet_logo_abs(array $event): string
{
    $rel = trim((string)($event['logo_path'] ?? ''));
    if ($rel === '') {
        return '';
    }
    $abs = __DIR__ . '/../' . ltrim(str_replace('\\', '/', $rel), '/');
    return is_file($abs) ? $abs : '';
}

function org_booklet_yaiti_logo(): string
{
    $abs = __DIR__ . '/../assets/logo-yaiti.png';
    return is_file($abs) ? $abs : '';
}

function org_booklet_qr_asset(): string
{
    $abs = __DIR__ . '/../assets/qr-situations-bank.png';
    return is_file($abs) ? $abs : '';
}

function org_booklet_type_order(): array
{
    return ['классика', 'экспресс', 'парный'];
}

function org_booklet_type_label(string $type): string
{
    return match ($type) {
        'классика' => 'Классические',
        'экспресс' => 'Экспресс',
        'парный' => 'Парные',
        default => $type,
    };
}

function org_booklet_situations_all(mysqli $db): array
{
    $res = $db->query(
        "SELECT id, code, num, duel_type, description, roles_json
         FROM situations
         WHERE is_published = 1
         ORDER BY CASE duel_type WHEN 'классика' THEN 0 WHEN 'экспресс' THEN 1 WHEN 'парный' THEN 2 ELSE 3 END,
                  num IS NULL, num, code"
    );
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    return $rows;
}

function org_booklet_situations_grid(mysqli $db, int $eventId): array
{
    $st = $db->prepare(
        'SELECT s.id, s.code, s.num, s.duel_type, s.description, s.roles_json,
                MIN(d.sort_order) AS first_order
         FROM duels d
         JOIN situations s ON s.id = d.situation_id
         WHERE d.event_id = ? AND d.situation_id IS NOT NULL
         GROUP BY s.id, s.code, s.num, s.duel_type, s.description, s.roles_json
         ORDER BY first_order'
    );
    $st->bind_param('i', $eventId);
    $st->execute();
    $res = $st->get_result();
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    $st->close();
    return $rows;
}

function org_booklet_group(array $rows): array
{
    $byType = [];
    foreach ($rows as $row) {
        $type = (string)($row['duel_type'] ?? '');
        if (!in_array($type, org_booklet_type_order(), true)) {
            $type = $type !== '' ? $type : 'классика';
        }
        $byType[$type][] = $row;
    }
    $out = [];
    foreach (org_booklet_type_order() as $type) {
        if (!empty($byType[$type])) {
            $out[$type] = $byType[$type];
            unset($byType[$type]);
        }
    }
    foreach ($byType as $type => $items) {
        $out[$type] = $items;
    }
    return $out;
}

function org_booklet_roles_html(string $rolesJson, string $type): string
{
    $raw = trim($rolesJson);
    if ($raw === '') {
        return '';
    }
    $roles = json_decode($raw, true);
    if (!is_array($roles) || !$roles) {
        return '';
    }
    $isExpress = $type === 'экспресс';
    $items = '';
    foreach ($roles as $role) {
        if (!is_array($role) || trim((string)($role['Role'] ?? '')) === '') {
            continue;
        }
        $name = htmlspecialchars((string)$role['Role'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($isExpress && trim((string)($role['Phrase'] ?? '')) !== '') {
            $text = '<em>' . htmlspecialchars((string)$role['Phrase'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</em>';
        } elseif (trim((string)($role['Goals'] ?? '')) !== '') {
            $text = htmlspecialchars((string)$role['Goals'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        } else {
            $text = '';
        }
        $items .= '<p class="role"><b>' . $name . '</b>'
            . ($text !== '' ? ' — ' . $text : '') . '</p>';
    }
    if ($items === '') {
        return '';
    }
    return '<div class="roles"><div class="roles-h">Роли и интересы</div>' . $items . '</div>';
}

function org_booklet_sit_parts(string $code): array
{
    $code = trim($code);
    if ($code !== '' && preg_match('/^(\d+[a-zA-Zа-яА-ЯёЁ]*)\s*[-–—]\s*(.+)$/u', $code, $m)) {
        return [trim($m[1]), trim($m[2])];
    }
    return ['', $code];
}

function org_booklet_situation_html(array $row, int $seq, ?float $pt = null): string
{
    $code = trim((string)($row['code'] ?? ''));
    $num = $row['num'] !== null && $row['num'] !== '' ? (string)(int)$row['num'] : '';
    $type = (string)($row['duel_type'] ?? '');
    $desc = (string)($row['description'] ?? '');
    [$codeNum, $name] = org_booklet_sit_parts($code);
    $numLabel = $codeNum !== '' ? $codeNum : $num;
    $title = $numLabel !== ''
        ? 'Ситуация ' . $numLabel . ($name !== '' ? ' — ' . $name : '')
        : ($name !== '' ? $name : 'Ситуация');
    $style = $pt !== null && abs($pt - 10.0) > 0.01 ? ' style="font-size:' . $pt . 'pt"' : '';
    $html = '<div class="sit"' . $style . '>';
    $html .= '<tocentry content="' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" level="1" />';
    $html .= '<div class="sit-h">' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</div>';
    if (trim($desc) !== '') {
        $html .= '<div class="sit-desc">' . $desc . '</div>';
    }
    $html .= org_booklet_roles_html((string)($row['roles_json'] ?? ''), $type);
    $html .= '</div>';
    return $html;
}

function org_booklet_collegia(): array
{
    return [
        ['code' => 'hiring', 'title' => 'Судьи, нанимающиеся на работу'],
        ['code' => 'negotiations', 'title' => 'Судьи, отправляющие на переговоры'],
        ['code' => 'property', 'title' => 'Судьи, доверяющие собственность'],
    ];
}

function org_booklet_collegia_html(array $collegia): string
{
    $code = (string)$collegia['code'];
    $title = (string)$collegia['title'];
    $html = '<div class="collegia"><tocentry content="' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" level="0" />'
        . '<h1 class="sec">' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h1>';
    $photo = __DIR__ . '/../assets/judge/' . $code . '.jpg';
    if (is_file($photo)) {
        $html .= '<div class="collegia-photo"><img src="' . htmlspecialchars($photo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" height="68mm"></div>';
    }
    $content = __DIR__ . '/../content/judge/' . $code . '.html';
    if (is_file($content)) {
        $html .= (string)file_get_contents($content);
    } else {
        $html .= '<p class="muted">Памятка не заполнена.</p>';
    }
    $html .= '</div>';
    return $html;
}

function org_booklet_header_html(string $center, string $yaiti, string $eventLogo): string
{
    $html = '<table class="hdr" width="100%"><tr>';
    $html .= '<td class="hdr-l" width="22%">';
    if ($yaiti !== '') {
        $html .= '<img src="' . htmlspecialchars($yaiti, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" height="9mm">';
    }
    $html .= '</td><td class="hdr-c" width="56%">'
        . htmlspecialchars($center, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td><td class="hdr-r" width="22%">';
    if ($eventLogo !== '') {
        $html .= '<img src="' . htmlspecialchars($eventLogo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" height="12mm">';
    }
    $html .= '</td></tr></table>';
    return $html;
}

function org_booklet_date_text(array $event): string
{
    $start = substr((string)($event['starts_on'] ?? ''), 0, 10);
    $end = substr((string)($event['ends_on'] ?? ''), 0, 10);
    if ($start === '' || $start === '0000-00-00') {
        return '';
    }
    $startText = date('d.m.Y', strtotime($start));
    if ($end !== '' && $end !== '0000-00-00' && $end !== $start) {
        return $startText . ' — ' . date('d.m.Y', strtotime($end));
    }
    return $startText;
}

function org_booklet_cover_html(array $event, array $doc, string $yaiti, string $eventLogo): string
{
    $title = htmlspecialchars((string)$doc['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $eventTitle = htmlspecialchars((string)$event['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $date = htmlspecialchars(org_booklet_date_text($event), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<div class="cover">';
    $html .= '<div class="cover-brand">' . ($yaiti !== '' ? '<img src="' . htmlspecialchars($yaiti, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" height="28">' : '') . '</div>';
    $html .= '<div class="cover-title">' . $title . '</div>';
    $html .= '<div class="cover-event">' . $eventTitle . '</div>';
    if ($date !== '') {
        $html .= '<div class="cover-date">' . $date . '</div>';
    }
    if ($eventLogo !== '') {
        $html .= '<div class="cover-logo"><img src="' . htmlspecialchars($eventLogo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" height="55mm"></div>';
    }
    $qr = org_booklet_qr_asset();
    if ($qr !== '') {
        $html .= '<div class="cover-qr"><img src="' . htmlspecialchars($qr, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" height="32mm"></div>';
    }
    $html .= '<div class="cover-qr-note">Банк ситуаций</div>';
    $html .= '</div>';
    return $html;
}

function org_booklet_qr_sheet_html(array $event): string
{
    $eventTitle = htmlspecialchars((string)$event['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $date = htmlspecialchars(org_booklet_date_text($event), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $url = htmlspecialchars(ORG_BOOKLET_BANK_URL, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $qr = org_booklet_qr_asset();
    $html = '<div class="qr-sheet">'
        . '<div class="qr-title">Банк ситуаций</div>'
        . '<div class="qr-event">' . $eventTitle . ($date !== '' ? ' · ' . $date : '') . '</div>';
    if ($qr !== '') {
        $html .= '<div class="qr-code"><img src="' . htmlspecialchars($qr, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" width="80mm"></div>';
    }
    $html .= '<div class="qr-note">Отсканируйте QR-код, чтобы открыть банк ситуаций<br>на телефоне. Авторизация не нужна.</div>'
        . '<div class="qr-url">' . $url . '</div>'
        . '</div>';
    return $html;
}

/**
 * Возвращает части документа: html + заголовок колонтитула (null — без колонтитула).
 */
function org_booklet_parts(mysqli $db, array $event, string $docId): array
{
    $doc = org_booklet_doc($docId);
    if ($doc === null) {
        return [];
    }
    $yaiti = org_booklet_yaiti_logo();
    $eventLogo = org_booklet_logo_abs($event);
    $cover = org_booklet_cover_html($event, $doc, $yaiti, $eventLogo);

    if ($docId === 'qr') {
        return [[
            'html' => org_booklet_qr_sheet_html($event),
            'header' => null,
        ]];
    }

    $parts = [['html' => $cover, 'header' => null]];
    $center = (string)$doc['title'];
    $toc = '<tocpagebreak toc-bookmarkText="Содержание" toc-preHTML="&lt;h1&gt;Содержание&lt;/h1&gt;" />';

    $situations = $docId === 'bank'
        ? org_booklet_situations_all($db)
        : org_booklet_situations_grid($db, (int)$event['id']);

    if ($docId !== 'bank' && !$situations) {
        return ['error' => 'В сетке мероприятия нет назначенных ситуаций.'];
    }

    $collegia = $docId === 'judges' ? org_booklet_collegia() : [];
    $grouped = org_booklet_group($situations);
    $parts[] = ['html' => $toc, 'header' => $center];

    if ($collegia) {
        $first = true;
        foreach ($collegia as $item) {
            $parts[] = [
                'html' => ($first ? '' : '<pagebreak />') . org_booklet_collegia_html($item),
                'header' => (string)$item['title'],
            ];
            $first = false;
        }
    }

    $seq = 0;
    $firstGroup = true;
    foreach ($grouped as $type => $rows) {
        $label = org_booklet_type_label((string)$type);
        $break = ($firstGroup && !$collegia) ? '' : '<pagebreak />';
        $html = $break . '<div class="situations">';
        $html .= '<h1 class="sec"><tocentry content="' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" level="0" />'
            . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h1>';
        foreach ($rows as $row) {
            $seq++;
            $pt = org_booklet_situation_pt($row, $label);
            $html .= org_booklet_situation_html($row, $seq, $pt);
        }
        $html .= '</div>';
        $parts[] = ['html' => $html, 'header' => $center];
        $firstGroup = false;
    }

    return $parts;
}

function org_booklet_css(): string
{
    return '
    body { font-family: dejavusans, sans-serif; font-size: 10pt; color: #111; }
    .hdr { border-bottom: 0.4mm solid #1d4f91; padding-bottom: 2mm; }
    .hdr-l { text-align: left; }
    .hdr-c { text-align: center; font-size: 8.5pt; color: #444; }
    .hdr-r { text-align: right; }
    .cover { text-align: center; }
    .cover-brand { margin-top: 18mm; }
    .cover-title { font-size: 24pt; font-weight: bold; margin-top: 28mm; }
    .cover-event { font-size: 15pt; margin-top: 6mm; }
    .cover-date { font-size: 12pt; color: #444; margin-top: 3mm; }
    .cover-logo { margin-top: 16mm; }
    .cover-qr { margin-top: 12mm; }
    .cover-qr-note { font-size: 9pt; color: #666; }
    .qr-sheet { text-align: center; }
    .qr-title { font-size: 26pt; font-weight: bold; margin-top: 22mm; }
    .qr-event { font-size: 13pt; color: #444; margin-top: 4mm; }
    .qr-code { margin-top: 18mm; }
    .qr-note { font-size: 13pt; margin-top: 10mm; line-height: 1.5; }
    .qr-url { font-size: 9pt; color: #666; margin-top: 6mm; }
    h1.sec { font-size: 17pt; color: #1d4f91; border-bottom: 0.5mm solid #1d4f91;
             padding-bottom: 2mm; margin: 0 0 6mm 0; }
    .collegia { }
    .collegia h1.sec { }
    .collegia-photo { text-align: center; margin: 4mm 0 6mm 0; }
    .sit { border: 0.3mm solid #bbb; padding: 4mm; margin-bottom: 7mm; page-break-inside: avoid; }
    .sit-h { font-size: 1.3em; font-weight: bold; }
    .sit-orig { font-weight: normal; color: #666; }
    .sit-code { font-size: 0.9em; color: #666; margin-top: 0.5mm; }
    .sit-desc { margin-top: 3mm; line-height: 1.35; }
    .sit-desc p { margin: 0 0 2mm 0; }
    .roles { margin-top: 3mm; border-top: 0.3mm solid #ddd; padding-top: 2mm; }
    .roles-h { font-weight: bold; font-size: 0.95em; color: #1d4f91; margin-bottom: 1mm; }
    .role { margin: 0 0 1.5mm 0; font-size: 0.95em; }
    .memo-lead { margin: 0; }
    .memo-say { color: #c00000; font-weight: bold; margin: 1mm 0 3mm 0; line-height: 1.3; }
    .memo-text { margin: 0 0 2mm 0; line-height: 1.35; }
    .memo-list { margin: 0 0 4mm 0; padding-left: 7mm; }
    .memo-list li { margin-bottom: 1.5mm; line-height: 1.3; }
    h2.crit-h { font-size: 13pt; color: #1d4f91; margin: 0 0 2mm 0; page-break-before: always; }
    table.crit { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
    table.crit th { background: #1d4f91; color: #fff; text-align: left; padding: 1.5mm 2mm; }
    table.crit td { border: 0.2mm solid #bbb; padding: 1.2mm 2mm; vertical-align: top;
                    width: 50%; line-height: 1.25; }
    table.crit tr { page-break-inside: avoid; }
    .muted { color: #888; }
    ';
}

function org_booklet_mpdf(): \Mpdf\Mpdf
{
    return new \Mpdf\Mpdf([
        'mode' => 'utf-8',
        'format' => 'A4',
        'default_font' => 'dejavusans',
        'tempDir' => __DIR__ . '/../vendor/mpdf/mpdf/mpdf/tmp',
        'basepath' => __DIR__ . '/..',
        'margin_top' => 30,
        'margin_header' => 8,
        'margin_bottom' => 16,
        'margin_footer' => 8,
    ]);
}

function org_booklet_situation_pt(array $row, string $label): ?float
{
    if (!class_exists('\\Mpdf\\Mpdf')) {
        return null;
    }
    $plain = strip_tags((string)($row['description'] ?? '')) . (string)($row['roles_json'] ?? '');
    if (mb_strlen($plain) < 1100) {
        return null;
    }
    $labelHtml = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    foreach ([10.0, 9.5, 9.0, 8.5, 8.0, 7.5] as $pt) {
        $mpdf = org_booklet_mpdf();
        $mpdf->WriteHTML('<style>' . org_booklet_css() . '</style>');
        $mpdf->WriteHTML('<h1 class="sec">' . $labelHtml . '</h1>' . org_booklet_situation_html($row, 1, $pt));
        $fits = $mpdf->page === 1 && $mpdf->y < $mpdf->PageBreakTrigger;
        unset($mpdf);
        if ($fits) {
            return $pt < 9.99 ? $pt : null;
        }
    }
    return 7.5;
}

function org_booklet_output(mysqli $db, int $eventId, string $docId): void
{
    $event = org_booklet_event($db, $eventId);
    $doc = org_booklet_doc($docId);
    if (!$event || $doc === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Документ не найден.';
        return;
    }
    $vendor = __DIR__ . '/../vendor/mpdf/autoload.php';
    if (!is_file($vendor)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Не установлен mPDF.';
        return;
    }
    @ini_set('memory_limit', '256M');
    @set_time_limit(180);
    require_once $vendor;
    $parts = org_booklet_parts($db, $event, $docId);
    if (isset($parts['error'])) {
        http_response_code(409);
        header('Content-Type: text/plain; charset=utf-8');
        echo (string)$parts['error'];
        return;
    }

    $mpdf = org_booklet_mpdf();
    $mpdf->SetTitle((string)$doc['title']);
    $mpdf->WriteHTML('<style>' . org_booklet_css() . '</style>');
    $yaiti = org_booklet_yaiti_logo();
    $eventLogo = org_booklet_logo_abs($event);
    foreach ($parts as $part) {
        if ($part['header'] !== null) {
            $mpdf->SetHTMLHeader(org_booklet_header_html((string)$part['header'], $yaiti, $eventLogo));
        }
        $mpdf->WriteHTML((string)$part['html']);
    }

    $slug = preg_replace('/[^a-z0-9_-]+/i', '-', (string)($event['slug'] ?? ''));
    $slug = trim((string)$slug, '-');
    $base = $slug !== '' ? $slug : ('event-' . (int)$event['id']);
    $name = 'situations-' . $base . '-' . $docId . '.pdf';
    $mpdf->Output($name, \Mpdf\Output\Destination::DOWNLOAD);
}
