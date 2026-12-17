<?php
/** Standalone CLI regression: read and write real XLS/XLSX files, without CMS or DB. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!extension_loaded('zip')) {
    fwrite(STDERR, "EXCEL_RUNTIME_FAILED=zip extension required\n");
    exit(1);
}
error_reporting(E_ALL);
$warnings = array();
$failed = false;
set_error_handler(function ($severity, $message, $file, $line) use (&$warnings) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    if (in_array($severity, array(E_DEPRECATED, E_USER_DEPRECATED, E_WARNING, E_USER_WARNING, E_NOTICE, E_USER_NOTICE), true)) {
        $key = $file . ':' . $line . ' | ' . $message;
        $warnings[$key] = ($warnings[$key] ?? 0) + 1;
        return true;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

require __DIR__ . '/../plugins/PHPExcel.php';

foreach (array('Excel2007', 'Excel5') as $format) {
    $file = null;
    try {
        $file = tempnam(sys_get_temp_dir(), 'nwd-excel-');
        if ($file === false) {
            throw new RuntimeException('Unable to allocate temporary file.');
        }
        $book = new PHPExcel();
        $sheet = $book->getActiveSheet();
        $sheet->setCellValue('A1', 'NWD PHP84');
        $sheet->setCellValue('B1', '=1+2');
        $sheet->getStyle('A1')->getFont()->setBold(true);
        PHPExcel_IOFactory::createWriter($book, $format)->save($file);

        $loaded = PHPExcel_IOFactory::createReader($format)->load($file);
        $sheet = $loaded->getActiveSheet();
        if ($sheet->getCell('A1')->getValue() !== 'NWD PHP84') {
            throw new RuntimeException('Excel content mismatch');
        }
        if ((float) $sheet->getCell('B1')->getCalculatedValue() !== 3.0) {
            throw new RuntimeException('Excel formula mismatch');
        }
        if ($sheet->getStyle('A1')->getFont()->getBold() !== true) {
            throw new RuntimeException('Excel style mismatch');
        }

        $book->disconnectWorksheets();
        $loaded->disconnectWorksheets();
        echo 'EXCEL_DATA_OK=' . $format . PHP_EOL;
    } catch (Throwable $e) {
        $failed = true;
        echo 'EXCEL_RUNTIME_FAILED=' . $format . PHP_EOL;
        echo get_class($e) . ': ' . $e->getMessage() . PHP_EOL;
        echo $e->getFile() . ':' . $e->getLine() . PHP_EOL;
    } finally {
        if (is_string($file) && is_file($file)) {
            unlink($file);
        }
    }
}

foreach ($warnings as $message => $count) {
    echo 'EXCEL_WARNING=' . $message . ' | count=' . $count . PHP_EOL;
}
echo 'EXCEL_WARNING_TYPES=' . count($warnings) . PHP_EOL;
restore_error_handler();
if ($failed || count($warnings)) {
    exit(1);
}
echo "EXCEL_RUNTIME_COMPLETE_OK\n";
