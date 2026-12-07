<?php
declare(strict_types=1);

// Preparar texto especial para que pueda escribirse dentro de un PDF
function pdf_literal(string $value): string
{
  $value = preg_replace('/[\r\n\t]+/', ' ', $value);
  if (function_exists('iconv')) {
    $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT', $value);
    if ($converted !== false) {
      $value = $converted;
    }
  }

  return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $value);
}

// Generar un documento PDF paginado a partir de columnas y registros
function create_report_pdf(array $rows, string $title, array $columns): string
{
  $pages = [];
  $pageLines = [];
  $pageRowCount = 0;
  foreach ($rows as $row) {
    $values = [];
    foreach ($columns as $column) {
      $values[] = (string) ($row[$column['key']] ?? '—');
    }
    $wrappedLines = explode("\n", wordwrap(implode(' | ', $values), 100, "\n", true));

    if ($pageRowCount > 0 && ($pageRowCount >= 46 || count($pageLines) + count($wrappedLines) > 55)) {
      $pages[] = $pageLines;
      $pageLines = [];
      $pageRowCount = 0;
    }

    $pageLines = array_merge($pageLines, $wrappedLines);
    $pageRowCount++;
  }

  if ($pageRowCount > 0 || !$pages) {
    $pages[] = $pageLines;
  }

  $objects = [
    1 => '<< /Type /Catalog /Pages 2 0 R >>',
    3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
  ];
  $pageReferences = [];

  foreach ($pages as $pageIndex => $pageContent) {
    $pageObject = 4 + $pageIndex * 2;
    $contentObject = $pageObject + 1;
    $pageReferences[] = $pageObject . ' 0 R';
    $lines = [
      $title,
      'Generado: ' . date('Y-m-d H:i:s') . '    Pagina ' . ($pageIndex + 1) . ' de ' . count($pages),
      str_repeat('-', 100),
      implode(' | ', array_column($columns, 'label')),
      str_repeat('-', 100),
    ];
    $lines = array_merge($lines, $pageContent);
    if (!$pageContent) {
      $lines[] = 'No hay registros para mostrar.';
    }

    $commands = "BT\n/F1 8 Tf\n50 755 Td\n11 TL\n";
    foreach ($lines as $line) {
      $commands .= '(' . pdf_literal($line) . ") Tj\nT*\n";
    }
    $commands .= "ET\n";

    $objects[$pageObject] =
      '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents ' .
      $contentObject . ' 0 R >>';
    $objects[$contentObject] = '<< /Length ' . strlen($commands) . " >>\nstream\n" . $commands . "endstream";
  }

  // Definir el árbol de páginas y calcular posiciones de los objetos
  $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageReferences) . '] /Count ' . count($pages) . ' >>';
  ksort($objects);
  $pdf = "%PDF-1.4\n";
  $offsets = [0];
  $maxObject = max(array_keys($objects));

  for ($id = 1; $id <= $maxObject; $id++) {
    $offsets[$id] = strlen($pdf);
    $pdf .= $id . " 0 obj\n" . $objects[$id] . "\nendobj\n";
  }

  $xrefOffset = strlen($pdf);
  $pdf .= "xref\n0 " . ($maxObject + 1) . "\n0000000000 65535 f \n";
  for ($id = 1; $id <= $maxObject; $id++) {
    $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
  }
  $pdf .= "trailer\n<< /Size " . ($maxObject + 1) . " /Root 1 0 R >>\n";
  $pdf .= "startxref\n" . $xrefOffset . "\n%%EOF";

  return $pdf;
}




