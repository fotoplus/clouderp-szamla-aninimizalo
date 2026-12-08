<?php
declare(strict_types=1);

$pdfDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'pdf';
$downloadDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'download';
$scriptPath = __DIR__ . DIRECTORY_SEPARATOR . 'szamla_anonimizalo.py';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ensureDirectory(string $directory): void
{
    if (is_link($directory)) {
        throw new RuntimeException('A célmappa nem lehet szimbolikus hivatkozás.');
    }

    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Nem sikerült létrehozni a mappát: ' . basename($directory));
    }
}

function clearDirectoryContents(string $directory): void
{
    if (is_link($directory)) {
        throw new RuntimeException('A célmappa nem lehet szimbolikus hivatkozás.');
    }

    ensureDirectory($directory);

    foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $entry) {
        $path = $entry->getPathname();

        if ($entry->isLink() || !$entry->isDir()) {
            if (!unlink($path)) {
                throw new RuntimeException('Nem sikerült törölni: ' . $entry->getFilename());
            }
            continue;
        }

        clearDirectoryContents($path);
        if (!rmdir($path)) {
            throw new RuntimeException('Nem sikerült törölni a mappát: ' . $entry->getFilename());
        }
    }
}

function pythonCommand(): array
{
    $configuredPython = getenv('PYTHON_BINARY');
    if ($configuredPython !== false && $configuredPython !== '') {
        return [$configuredPython];
    }

    $candidates = PHP_OS_FAMILY === 'Windows'
        ? [
            __DIR__ . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'Scripts' . DIRECTORY_SEPARATOR . 'python.exe',
            dirname(__DIR__) . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'Scripts' . DIRECTORY_SEPARATOR . 'python.exe',
        ]
        : [
            __DIR__ . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'python',
            dirname(__DIR__) . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'python',
        ];

    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            return [$candidate];
        }
    }

    return PHP_OS_FAMILY === 'Windows' ? ['py', '-3.13'] : ['python3.13'];
}

function processInvoiceList(array $upload, string $scriptPath, string $pdfDirectory): array
{
    if (!isset($upload['error'], $upload['tmp_name'], $upload['name']) || !is_string($upload['name'])) {
        throw new RuntimeException('Nem érkezett feltöltött számlalista.');
    }

    if ($upload['error'] !== UPLOAD_ERR_OK) {
        $errors = [
            UPLOAD_ERR_INI_SIZE => 'A fájl meghaladja a PHP feltöltési méretkorlátját.',
            UPLOAD_ERR_FORM_SIZE => 'A fájl meghaladja a feltöltési méretkorlátot.',
            UPLOAD_ERR_PARTIAL => 'A fájl feltöltése nem fejeződött be.',
            UPLOAD_ERR_NO_FILE => 'Válassz ki egy TXT-fájlt.',
        ];
        throw new RuntimeException($errors[$upload['error']] ?? 'A fájl feltöltése sikertelen.');
    }

    if (strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION)) !== 'txt') {
        throw new RuntimeException('A számlalistának TXT-fájlnak kell lennie.');
    }

    if (!is_uploaded_file($upload['tmp_name'])) {
        throw new RuntimeException('A feltöltött fájl ellenőrzése sikertelen.');
    }

    if (!is_file($scriptPath)) {
        throw new RuntimeException('Nem található a Python-script.');
    }

    if (!function_exists('proc_open')) {
        throw new RuntimeException('A PHP proc_open funkciója nem érhető el a szerveren.');
    }

    $jobDirectory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . 'szamla-' . bin2hex(random_bytes(12));

    if (!mkdir($jobDirectory, 0700)) {
        throw new RuntimeException('Nem sikerült létrehozni az ideiglenes feldolgozási mappát.');
    }

    $stdoutPath = $jobDirectory . DIRECTORY_SEPARATOR . 'stdout.txt';
    $stderrPath = $jobDirectory . DIRECTORY_SEPARATOR . 'stderr.txt';
    $inputPath = $jobDirectory . DIRECTORY_SEPARATOR . 'szamlak.txt';
    $result = null;

    try {
        if (!move_uploaded_file($upload['tmp_name'], $inputPath)) {
            throw new RuntimeException('Nem sikerült az ideiglenes feldolgozási mappába menteni a listát.');
        }

        $command = array_merge(pythonCommand(), [$scriptPath, $inputPath]);
        $process = proc_open(
            $command,
            [
                0 => ['pipe', 'r'],
                1 => ['file', $stdoutPath, 'w'],
                2 => ['file', $stderrPath, 'w'],
            ],
            $pipes,
            __DIR__
        );

        if (!is_resource($process)) {
            throw new RuntimeException('Nem sikerült elindítani a Python-scriptet.');
        }

        fclose($pipes[0]);
        set_time_limit(0);
        ignore_user_abort(true);
        $exitCode = proc_close($process);

        $stdout = is_file($stdoutPath) ? trim((string) file_get_contents($stdoutPath)) : '';
        $stderr = is_file($stderrPath) ? trim((string) file_get_contents($stderrPath)) : '';
        $generatedDirectory = $jobDirectory . DIRECTORY_SEPARATOR . 'pdf';
        $generatedPdfs = is_dir($generatedDirectory)
            ? glob($generatedDirectory . DIRECTORY_SEPARATOR . '*.pdf')
            : [];
        $copied = 0;
        $copyErrors = [];

        ensureDirectory($pdfDirectory);

        foreach ($generatedPdfs ?: [] as $generatedPdf) {
            if (is_link($generatedPdf) || !is_file($generatedPdf)) {
                continue;
            }

            $filename = basename($generatedPdf);
            $destination = $pdfDirectory . DIRECTORY_SEPARATOR . $filename;
            if (file_exists($destination)) {
                $copyErrors[] = $filename . ': már létezik, nem írtam felül.';
                continue;
            }

            $temporaryPath = tempnam($pdfDirectory, '.pdf-');
            if ($temporaryPath === false) {
                $copyErrors[] = $filename . ': nem sikerült ideiglenes fájlt létrehozni.';
                continue;
            }

            if (!copy($generatedPdf, $temporaryPath) || !rename($temporaryPath, $destination)) {
                if (file_exists($temporaryPath)) {
                    unlink($temporaryPath);
                }
                $copyErrors[] = $filename . ': nem sikerült átmásolni a pdf mappába.';
                continue;
            }

            $copied++;
        }

        $messages = ['Átmásolt PDF-ek: ' . $copied . '.'];
        if ($exitCode !== 0) {
            $messages[] = 'A feldolgozás hibákkal zárult (kilépési kód: ' . $exitCode . ').';
        }
        if ($copyErrors) {
            $messages[] = implode("\n", $copyErrors);
        }

        $details = array_filter([$stdout, $stderr]);
        $result = [
            'message' => implode("\n", $messages),
            'details' => implode("\n", $details),
            'success' => $exitCode === 0 && !$copyErrors,
        ];
    } finally {
        clearDirectoryContents($jobDirectory);
        if (!rmdir($jobDirectory)) {
            throw new RuntimeException('Nem sikerült eltávolítani az ideiglenes feldolgozási mappát.');
        }
    }

    return $result;
}

function createPdfArchive(string $pdfDirectory, string $downloadDirectory): string
{
    if (!class_exists(ZipArchive::class)) {
        throw new RuntimeException('A PHP ZipArchive bővítménye nincs telepítve vagy engedélyezve.');
    }

    ensureDirectory($pdfDirectory);
    ensureDirectory($downloadDirectory);

    $pdfs = glob($pdfDirectory . DIRECTORY_SEPARATOR . '*.pdf') ?: [];
    $pdfs = array_values(array_filter(
        $pdfs,
        static fn(string $path): bool => is_file($path) && !is_link($path)
    ));

    if (!$pdfs) {
        throw new RuntimeException('A pdf mappában nincs tömöríthető PDF-fájl.');
    }

    sort($pdfs, SORT_STRING);
    $filename = date('Y-m-d-His') . '-' . bin2hex(random_bytes(8)) . '.zip';
    $archivePath = $downloadDirectory . DIRECTORY_SEPARATOR . $filename;
    $archive = new ZipArchive();
    $opened = $archive->open($archivePath, ZipArchive::CREATE | ZipArchive::EXCL);

    if ($opened !== true) {
        throw new RuntimeException('Nem sikerült létrehozni a ZIP-fájlt.');
    }

    try {
        foreach ($pdfs as $pdf) {
            if (!$archive->addFile($pdf, basename($pdf))) {
                throw new RuntimeException('Nem sikerült a ZIP-hez adni: ' . basename($pdf));
            }
        }
    } catch (Throwable $exception) {
        $archive->close();
        unlink($archivePath);
        throw $exception;
    }

    if (!$archive->close()) {
        if (file_exists($archivePath)) {
            unlink($archivePath);
        }
        throw new RuntimeException('Nem sikerült lezárni a ZIP-fájlt.');
    }

    return $filename;
}

if (isset($_GET['download'])) {
    $filename = is_string($_GET['download']) ? $_GET['download'] : '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}-\d{6}-[a-f0-9]{16}\.zip$/D', $filename)) {
        http_response_code(404);
        exit;
    }

    $archivePath = $downloadDirectory . DIRECTORY_SEPARATOR . $filename;
    if (is_link($archivePath) || !is_file($archivePath)) {
        http_response_code(404);
        exit;
    }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . (string) filesize($archivePath));
    readfile($archivePath);
    exit;
}

$message = '';
$details = '';
$error = '';
$archiveFilename = '';

try {
    ensureDirectory($pdfDirectory);
    ensureDirectory($downloadDirectory);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';

        switch ($action) {
            case 'process':
                $result = processInvoiceList($_FILES['invoice_list'] ?? [], $scriptPath, $pdfDirectory);
                if ($result['success']) {
                    $message = $result['message'];
                } else {
                    $error = $result['message'];
                }
                $details = $result['details'];
                break;

            case 'archive':
                $archiveFilename = createPdfArchive($pdfDirectory, $downloadDirectory);
                $message = 'Elkészült a ZIP-fájl.';
                break;

            case 'clear_pdf':
                clearDirectoryContents($pdfDirectory);
                $message = 'A pdf mappa kiürült.';
                break;

            case 'clear_download':
                clearDirectoryContents($downloadDirectory);
                $message = 'A download mappa kiürült.';
                break;

            default:
                throw new RuntimeException('Ismeretlen művelet.');
        }
    }
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}

$archives = [];
if (is_dir($downloadDirectory) && !is_link($downloadDirectory)) {
    foreach (new FilesystemIterator($downloadDirectory, FilesystemIterator::SKIP_DOTS) as $entry) {
        if (!$entry->isLink() && $entry->isFile() && strtolower($entry->getExtension()) === 'zip') {
            $archives[] = $entry->getFilename();
        }
    }
}
rsort($archives, SORT_STRING);
?>
<!doctype html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Számlák anonimizálása</title>
    <style>
        body { font: 16px/1.5 system-ui, sans-serif; max-width: 760px; margin: 3rem auto; padding: 0 1rem; color: #202124; }
        h1 { line-height: 1.2; }
        section { margin: 1.5rem 0; padding: 1.25rem; border: 1px solid #dadce0; border-radius: 8px; }
        form { margin: .75rem 0; }
        button { padding: .6rem 1rem; cursor: pointer; }
        input[type=file] { display: block; margin: .75rem 0; max-width: 100%; }
        .notice { padding: .8rem 1rem; border-radius: 6px; background: #e8f0fe; white-space: pre-line; }
        .error { background: #fce8e6; }
        pre { overflow-wrap: anywhere; white-space: pre-wrap; background: #f8f9fa; padding: .8rem; }
        li { margin: .35rem 0; }
    </style>
</head>
<body>
    <h1>Számlák anonimizálása</h1>
    <p>Válaszd ki a tabulátorral tagolt számlalistát. A feldolgozott PDF-ek a <code>pdf</code> mappába kerülnek.</p>

    <?php if ($error !== ''): ?>
        <p class="notice error"><?= h($error) ?></p>
    <?php elseif ($message !== ''): ?>
        <p class="notice"><?= h($message) ?></p>
    <?php endif; ?>

    <?php if ($archiveFilename !== ''): ?>
        <p><a href="?download=<?= rawurlencode($archiveFilename) ?>">ZIP letöltése: <?= h($archiveFilename) ?></a></p>
    <?php endif; ?>

    <?php if ($details !== ''): ?>
        <details>
            <summary>Feldolgozási napló</summary>
            <pre><?= h($details) ?></pre>
        </details>
    <?php endif; ?>

    <section>
        <h2>Feldolgozás</h2>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="action" value="process">
            <label for="invoice-list">Számlalista (.txt)</label>
            <input id="invoice-list" type="file" name="invoice_list" accept=".txt,text/plain" required>
            <button type="submit">Számlák feldolgozása</button>
        </form>
    </section>

    <section>
        <h2>ZIP készítése</h2>
        <p>A <code>pdf</code> mappában található PDF-ekből egyedi nevű ZIP-fájl készül a <code>download</code> mappába.</p>
        <form method="post">
            <input type="hidden" name="action" value="archive">
            <button type="submit">PDF-ek tömörítése ZIP-be</button>
        </form>
        <?php if ($archives): ?>
            <h3>Korábbi ZIP-fájlok</h3>
            <ul>
                <?php foreach ($archives as $archive): ?>
                    <li><a href="?download=<?= rawurlencode($archive) ?>"><?= h($archive) ?></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section>
        <h2>Mappák ürítése</h2>
        <form method="post" onsubmit="return confirm('Biztosan törlöd a pdf mappa tartalmát?')">
            <input type="hidden" name="action" value="clear_pdf">
            <button type="submit">pdf mappa ürítése</button>
        </form>
        <form method="post" onsubmit="return confirm('Biztosan törlöd a download mappa tartalmát?')">
            <input type="hidden" name="action" value="clear_download">
            <button type="submit">download mappa ürítése</button>
        </form>
    </section>
</body>
</html>
