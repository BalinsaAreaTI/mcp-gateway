<?php
require __DIR__.'/tw-deps/vendor/autoload.php';
$pdf = (new Smalot\PdfParser\Parser)->parseFile(__DIR__.'/tw-muestra.pdf');
echo $pdf->getPages()[0]->getText();
echo "\nMATRICES\n";
foreach ($pdf->getPages()[0]->getDataTm() as $row) {
    if (trim($row[1]) !== '') { echo json_encode($row, JSON_UNESCAPED_UNICODE).PHP_EOL; }
}
