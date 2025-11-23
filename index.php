<?php
session_start();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$downloadDir = getenv("USERPROFILE") . "\\Downloads";

// API endpoint untuk live checking
if (isset($_GET['action']) && $_GET['action'] === 'check_files') {
    if (!hash_equals($_SESSION['csrf_token'], $_GET['csrf'] ?? '')) {
        http_response_code(403);
        echo json_encode(['error' => 'Invalid CSRF token']);
        exit;
    }

    $ids = json_decode($_GET['ids'] ?? '[]', true);
    if (!is_array($ids)) {
        echo json_encode(['error' => 'Invalid IDs']);
        exit;
    }

    $files = @scandir($downloadDir);
    if ($files === false) $files = [];
    $files = array_diff($files, ['.', '..']);

    $existing = [];
    $missing = [];
    $duplicates = [];

    foreach ($ids as $id) {
        $matched = [];
        foreach ($files as $f) {
            if (preg_match("/(?:^|[_-])(?:shutterstock[_-])?{$id}(?:\.|\b|\s|\(|\)|$)/i", $f)) {
                $matched[] = $f;
            }
        }

        if (count($matched) > 0) {
            $existing = array_merge($existing, $matched);
            if (count($matched) > 1) {
                $duplicates[$id] = $matched;
            }
        } else {
            $missing[] = $id;
        }
    }

    header('Content-Type: application/json');
    echo json_encode([
        'existing' => $existing,
        'missing' => $missing,
        'duplicates' => $duplicates
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf'] ?? '')) {
        die("Invalid CSRF token.");
    }

    $input = trim($_POST['links'] ?? '');
    if (strlen($input) > 10000) {
        die("Input terlalu panjang.");
    }

    $lines = preg_split('/\r\n|\r|\n/', $input);
    $ids = [];

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;

        if (preg_match_all('#https?://[^\s]+#i', $line, $urlMatches)) {
            foreach ($urlMatches[0] as $url) {
                $path = parse_url($url, PHP_URL_PATH);

                if (preg_match_all('#/image(?:-[a-z]+)?(?:/[^/]+)?(?:-[a-z]+)?-(\d{7,15})|/image-photo/(\d{7,15})#', $path, $matches1)) {
                    foreach ($matches1[1] as $i => $m1) {
                        $id = $m1 ?: $matches1[2][$i];
                        if ($id && ctype_digit($id)) $ids[] = $id;
                    }
                }

                if (preg_match_all('#(\d{7,15})#', $path, $matches2)) {
                    foreach ($matches2[1] as $id) {
                        if (ctype_digit($id) && strlen($id) >= 7) $ids[] = $id;
                    }
                }
            }
        }

        if (!preg_match('#https?://#', $line)) {
            if (preg_match_all('/\b\d{7,15}\b/', $line, $numMatches)) {
                foreach ($numMatches[0] as $num) {
                    if (preg_match('/^628\d{6,}$/', $num)) continue;
                    if (preg_match('/^\d{4}$/', $num)) continue;
                    $ids[] = $num;
                }
            }
        }
    }

    $ids = array_values(array_unique($ids));

    // Cek file lokal
    $files = @scandir($downloadDir);
    if ($files === false) $files = [];
    $files = array_diff($files, ['.', '..']);

    $existing = [];
    $missing = [];
    $duplicates = [];

    foreach ($ids as $id) {
        $matched = [];
        foreach ($files as $f) {
            if (preg_match("/(?:^|[_-])(?:shutterstock[_-])?{$id}(?:\.|\b|\s|\(|\)|$)/i", $f)) {
                $matched[] = $f;
            }
        }

        if (count($matched) > 0) {
            $existing = array_merge($existing, $matched);
            if (count($matched) > 1) {
                $duplicates[$id] = $matched;
            }
        } else {
            $missing[] = $id;
        }
    }

    $_SESSION['extracted_ids'] = $ids;
    $_SESSION['file_check'] = [
        'existing' => $existing,
        'missing' => $missing,
        'duplicates' => $duplicates
    ];

    header('Location: ' . htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'));
    exit;
}

$ids = $_SESSION['extracted_ids'] ?? [];
$fileCheck = $_SESSION['file_check'] ?? null;
unset($_SESSION['extracted_ids']);
unset($_SESSION['file_check']);
$didExtract = !empty($ids);

$currentFile = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="referrer" content="no-referrer">
    <meta http-equiv="Referrer-Policy" content="no-referrer">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Shutterstock ID Extractor</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', sans-serif;
            background: #f5f5f5;
            height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Header */
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 15px 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .header h1 {
            color: white;
            font-size: 20px;
            margin-bottom: 10px;
        }
        .tab-buttons {
            display: flex;
            gap: 8px;
        }
        .tab-buttons a {
            padding: 8px 16px;
            background: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.3);
            border-radius: 6px;
            text-decoration: none;
            color: white;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s;
        }
        .tab-buttons a:hover {
            background: rgba(255,255,255,0.3);
        }
        .tab-buttons a.active {
            background: white;
            color: #667eea;
            border-color: white;
        }

        /* Dashboard Grid - 3 Kolom */
        .dashboard {
            flex: 1;
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 15px;
            padding: 15px;
            overflow: hidden;
        }

        /* Card */
        .card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f0f0f0;
        }

        .card-title {
            font-size: 15px;
            font-weight: 600;
            color: #333;
        }

        .badge {
            background: #667eea;
            color: white;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }
        .badge.danger { background: #ef4444; }
        .badge.success { background: #10b981; }

        /* Live indicator */
        .live-indicator {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #10b981;
            color: white;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }
        .live-dot {
            width: 6px;
            height: 6px;
            background: white;
            border-radius: 50%;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.3; }
        }

        /* Textarea */
        textarea {
            flex: 1;
            border: 1px solid #e0e0e0;
            border-radius: 6px;
            padding: 10px;
            font-family: 'Consolas', monospace;
            font-size: 13px;
            resize: none;
            outline: none;
        }
        textarea:focus {
            border-color: #667eea;
        }

        /* Buttons */
        .btn-group {
            display: flex;
            gap: 6px;
            margin-top: 10px;
            flex-wrap: wrap;
        }

        button {
            flex: 1;
            padding: 9px 12px;
            border: none;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            white-space: nowrap;
            position: relative;
            overflow: hidden;
        }

        button[type="submit"] {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        button[type="submit"]:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
        }

        button.secondary {
            background: #6b7280;
            color: white;
        }
        button.secondary:hover { background: #4b5563; }

        /* Animasi sukses untuk tombol copy */
        button.secondary.copied {
            background: #10b981;
            animation: successPulse 0.4s ease;
        }

        @keyframes successPulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }

        button.success {
            background: #10b981;
            color: white;
        }
        button.success:hover { background: #059669; }

        button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none !important;
        }

        /* Icon checkmark animasi */
        button .checkmark {
            display: none;
            margin-left: 4px;
        }

        button.copied .checkmark {
            display: inline-block;
            animation: checkIn 0.3s ease;
        }

        @keyframes checkIn {
            0% { opacity: 0; transform: scale(0); }
            100% { opacity: 1; transform: scale(1); }
        }

        /* Stats Box */
        .stats {
            display: flex;
            gap: 8px;
            margin-bottom: 10px;
        }
        .stat-box {
            flex: 1;
            background: #f9fafb;
            padding: 10px;
            border-radius: 6px;
            text-align: center;
            transition: all 0.3s;
        }
        .stat-box.updated {
            background: #d1fae5;
            animation: statUpdate 0.5s ease;
        }
        @keyframes statUpdate {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }
        .stat-number {
            font-size: 22px;
            font-weight: 700;
            color: #667eea;
        }
        .stat-label {
            font-size: 11px;
            color: #6b7280;
            margin-top: 2px;
        }

        /* Card 3 Split 50-50 Vertical */
        .card.split-vertical {
            display: grid;
            grid-template-rows: auto 1fr 1fr;
            gap: 10px;
        }

        .split-section {
            display: flex;
            flex-direction: column;
            overflow: hidden;
            background: #f9fafb;
            border-radius: 6px;
            padding: 10px;
        }

        .split-header {
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 8px;
            color: #333;
        }

        .split-section textarea {
            flex: 1;
            min-height: 0;
            background: white;
        }

        /* Tombol di split section - 2 tombol side by side */
        .split-section .btn-group {
            margin-top: 8px;
        }

        .split-section .btn-group button {
            flex: 1;
            padding: 7px 10px;
            font-size: 12px;
        }

        /* Duplicate Alert */
        .dup-alert {
            background: #fef3c7;
            border-left: 4px solid #f59e0b;
            padding: 8px;
            border-radius: 6px;
            font-size: 12px;
            margin-top: 8px;
            max-height: 80px;
            overflow-y: auto;
        }
        .dup-item {
            padding: 3px 0;
            border-bottom: 1px solid #fde68a;
        }
        .dup-item:last-child { border-bottom: none; }

        /* Responsive */
        @media (max-width: 1200px) {
            .dashboard {
                grid-template-columns: 1fr;
                overflow-y: auto;
            }
            .card.split-vertical {
                grid-template-rows: auto auto auto;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>📸 Shutterstock ID Extractor</h1>
        <div class="tab-buttons">
            <a href="http://localhost:8000/index.php" class="<?= $currentFile === 'index.php' ? 'active' : '' ?>">shutterstock</a>
            <a href="http://localhost:8000/andex.php" class="<?= $currentFile === 'andex.php' ? 'active' : '' ?>">whatsapp extract</a>
            <a href="http://localhost:8000/duplikat.php" class="<?= $currentFile === 'duplikat.php' ? 'active' : '' ?>">duplikat</a>
        </div>
    </div>

    <form method="post" style="flex: 1; display: flex; flex-direction: column;">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <div class="dashboard">
            <!-- Card 1: Input -->
            <div class="card">
                <div class="card-header">
                    <span class="card-title">📥 Input URLs/Text</span>
                </div>
                <textarea id="links" name="links" placeholder="Paste URLs atau teks di sini…&#10;Satu link atau teks per baris"></textarea>
                <div class="btn-group">
                    <button type="submit">Extract IDs</button>
                </div>
            </div>

            <!-- Card 2: Results -->
            <div class="card">
                <div class="card-header">
                    <span class="card-title">📋 Hasil ID</span>
                    <?php if ($didExtract): ?>
                        <span class="badge"><?= count($ids) ?> IDs</span>
                    <?php endif; ?>
                </div>

                <?php if ($fileCheck): ?>
                <div class="stats">
                    <div class="stat-box" id="stat-missing">
                        <div class="stat-number"><?= count($fileCheck['missing']) ?></div>
                        <div class="stat-label">Belum Ada</div>
                    </div>
                    <div class="stat-box" id="stat-existing">
                        <div class="stat-number"><?= count($fileCheck['existing']) ?></div>
                        <div class="stat-label">Sudah Ada</div>
                    </div>
                </div>
                <?php endif; ?>

                <textarea id="output" readonly placeholder="ID akan muncul di sini…"><?= $didExtract ? htmlspecialchars(implode("\n", $ids)) : '' ?></textarea>

                <div class="btn-group">
                    <button type="button" class="secondary" onclick="copyOutput(this)" <?= $didExtract ? '' : 'disabled' ?>>
                        <span class="btn-text">Copy IDs</span>
                        <span class="checkmark">✓</span>
                    </button>
                    <button type="button" class="success" onclick="openSearch()" <?= $didExtract ? '' : 'disabled' ?>>Open Search</button>
                </div>
            </div>

            <!-- Card 3: Local Check Split 50-50 -->
            <div class="card split-vertical">
                <div class="card-header" style="border: none; padding-bottom: 0; margin-bottom: 0;">
                    <span class="card-title">💾 Status Lokal</span>
                    <div style="display: flex; gap: 6px; align-items: center;">
                        <?php if ($didExtract): ?>
                            <span class="live-indicator">
                                <span class="live-dot"></span>
                                LIVE
                            </span>
                        <?php endif; ?>
                        <span id="dup-badge" class="badge" style="background: #f59e0b; <?= ($fileCheck && count($fileCheck['duplicates']) > 0) ? '' : 'display: none;' ?>">
                            ⚠️ <span id="dup-count"><?= $fileCheck ? count($fileCheck['duplicates']) : 0 ?></span>
                        </span>
                    </div>
                </div>

                <!-- 50% Atas: Belum Ada -->
                <div class="split-section">
                    <div class="split-header">
                        ❌ Belum Ada
                        <span id="missing-count" style="color: #ef4444;">
                            <?php if ($fileCheck && count($fileCheck['missing']) > 0): ?>
                                (<?= count($fileCheck['missing']) ?>)
                            <?php endif; ?>
                        </span>
                    </div>
                    <textarea id="missing-list" readonly placeholder="ID yang belum didownload…"><?= $fileCheck ? implode("\n", $fileCheck['missing']) : '' ?></textarea>
                    <div class="btn-group">
                        <button type="button" class="secondary" onclick="copyText(this, 'missing-list')" id="copy-missing-btn" <?= ($fileCheck && count($fileCheck['missing']) > 0) ? '' : 'disabled' ?>>
                            <span class="btn-text">Copy</span>
                            <span class="checkmark">✓</span>
                        </button>
                        <button type="button" class="success" onclick="openSearchMissing()" id="search-missing-btn" <?= ($fileCheck && count($fileCheck['missing']) > 0) ? '' : 'disabled' ?>>Open Search</button>
                    </div>
                </div>

                <!-- 50% Bawah: Sudah Ada -->
                <div class="split-section">
                    <div class="split-header">
                        ✅ Sudah Ada
                        <span id="existing-count" style="color: #10b981;">
                            <?php if ($fileCheck && count($fileCheck['existing']) > 0): ?>
                                (<?= count($fileCheck['existing']) ?>)
                            <?php endif; ?>
                        </span>
                    </div>
                    <textarea id="existing-list" readonly placeholder="File yang sudah ada…"><?= $fileCheck ? implode("\n", $fileCheck['existing']) : '' ?></textarea>

                    <div id="dup-alert-container">
                        <?php if ($fileCheck && count($fileCheck['duplicates']) > 0): ?>
                        <div class="dup-alert" id="dup-alert">
                            <strong>⚠️ <span id="dup-alert-count"><?= count($fileCheck['duplicates']) ?></span> ID duplikat</strong>
                            <div id="dup-list">
                                <?php foreach ($fileCheck['duplicates'] as $id => $files): ?>
                                <div class="dup-item">
                                    <code><?= htmlspecialchars($id) ?></code> (<?= count($files) ?>x)
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </form>

    <script>
    // Store current IDs and CSRF token
    let currentIds = <?= $didExtract ? json_encode($ids) : '[]' ?>;
    const csrfToken = '<?= $_SESSION['csrf_token'] ?>';
    let liveCheckInterval = null;

    // Start live checking if we have IDs
    if (currentIds.length > 0) {
        startLiveCheck();
    }

    function startLiveCheck() {
        // Clear any existing interval
        if (liveCheckInterval) {
            clearInterval(liveCheckInterval);
        }

        // Check immediately
        checkFiles();

        // Then check every 3 seconds
        liveCheckInterval = setInterval(checkFiles, 3000);
    }

    function checkFiles() {
        if (currentIds.length === 0) return;

        const url = `?action=check_files&csrf=${encodeURIComponent(csrfToken)}&ids=${encodeURIComponent(JSON.stringify(currentIds))}`;

        fetch(url)
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    console.error('Error:', data.error);
                    return;
                }

                updateUI(data);
            })
            .catch(error => {
                console.error('Fetch error:', error);
            });
    }

    function updateUI(data) {
        // Update missing list
        const missingList = document.getElementById('missing-list');
        const oldMissingCount = missingList.value.split('\n').filter(l => l.trim()).length;
        const newMissingCount = data.missing.length;

        missingList.value = data.missing.join('\n');

        // Update existing list
        const existingList = document.getElementById('existing-list');
        const oldExistingCount = existingList.value.split('\n').filter(l => l.trim()).length;
        const newExistingCount = data.existing.length;

        existingList.value = data.existing.join('\n');

        // Update counts with animation if changed
        const missingCountSpan = document.getElementById('missing-count');
        if (oldMissingCount !== newMissingCount) {
            missingCountSpan.innerHTML = newMissingCount > 0 ? `(${newMissingCount})` : '';

            const statMissing = document.getElementById('stat-missing');
            if (statMissing) {
                statMissing.querySelector('.stat-number').textContent = newMissingCount;
                statMissing.classList.add('updated');
                setTimeout(() => statMissing.classList.remove('updated'), 500);
            }
        }

        const existingCountSpan = document.getElementById('existing-count');
        if (oldExistingCount !== newExistingCount) {
            existingCountSpan.innerHTML = newExistingCount > 0 ? `(${newExistingCount})` : '';

            const statExisting = document.getElementById('stat-existing');
            if (statExisting) {
                statExisting.querySelector('.stat-number').textContent = newExistingCount;
                statExisting.classList.add('updated');
                setTimeout(() => statExisting.classList.remove('updated'), 500);
            }
        }

        // Update duplicate info
        const dupCount = Object.keys(data.duplicates).length;
        const dupBadge = document.getElementById('dup-badge');
        const dupCountSpan = document.getElementById('dup-count');

        if (dupCount > 0) {
            dupBadge.style.display = '';
            dupCountSpan.textContent = dupCount;

            // Update dup alert
            let dupHtml = `<strong>⚠️ <span id="dup-alert-count">${dupCount}</span> ID duplikat</strong><div id="dup-list">`;
            for (const [id, files] of Object.entries(data.duplicates)) {
                dupHtml += `<div class="dup-item"><code>${id}</code> (${files.length}x)</div>`;
            }
            dupHtml += '</div>';

            const dupAlertContainer = document.getElementById('dup-alert-container');
            dupAlertContainer.innerHTML = `<div class="dup-alert" id="dup-alert">${dupHtml}</div>`;
        } else {
            dupBadge.style.display = 'none';
            document.getElementById('dup-alert-container').innerHTML = '';
        }

        // Update button states
        const copyMissingBtn = document.getElementById('copy-missing-btn');
        const searchMissingBtn = document.getElementById('search-missing-btn');

        if (newMissingCount > 0) {
            copyMissingBtn.disabled = false;
            searchMissingBtn.disabled = false;
        } else {
            copyMissingBtn.disabled = true;
            searchMissingBtn.disabled = true;
        }
    }

    function copyOutput(btn) {
        const out = document.getElementById('output');
        out.select();
        document.execCommand('copy');

        showCopySuccess(btn);
    }

    function copyText(btn, id) {
        const el = document.getElementById(id);
        if (!el.value.trim()) return;

        el.select();
        document.execCommand('copy');

        showCopySuccess(btn);
    }

    function showCopySuccess(btn) {
        btn.classList.add('copied');

        const btnText = btn.querySelector('.btn-text');
        const originalText = btnText.textContent;
        btnText.textContent = 'Copied';

        setTimeout(() => {
            btn.classList.remove('copied');
            btnText.textContent = originalText;
        }, 1500);
    }

    function openSearch() {
        const out = document.getElementById('output');
        const lines = out.value.trim().split(/\r?\n/).filter(l => l);
        if (!lines.length) return;

        const joined = lines.join('-');
        let url = `https://www.shutterstock.com/search/${joined}`;

        const win = window.open(url, '_blank');
        if (win) win.focus();
    }

    function openSearchMissing() {
        const missingList = document.getElementById('missing-list');
        const lines = missingList.value.trim().split(/\r?\n/).filter(l => l);
        if (!lines.length) return;

        const joined = lines.join('-');
        let url = `https://www.shutterstock.com/search/${joined}`;

        const win = window.open(url, '_blank');
        if (win) win.focus();
    }

    // Clear input on page load
    document.addEventListener('DOMContentLoaded', () => {
        document.getElementById('links').value = '';
    });

    // Stop live checking when page is hidden
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            if (liveCheckInterval) {
                clearInterval(liveCheckInterval);
            }
        } else {
            if (currentIds.length > 0) {
                startLiveCheck();
            }
        }
    });

    // Cleanup on page unload
    window.addEventListener('beforeunload', () => {
        if (liveCheckInterval) {
            clearInterval(liveCheckInterval);
        }
    });
    </script>
</body>
</html>
