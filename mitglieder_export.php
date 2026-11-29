<?php
// mitglieder_export.php – Mitgliederliste als CSV (mit den Filtern der Mitgliederliste); passt zu mitglieder_import.php
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
Session::requirePermission('mitglieder', 'lesen');

// Gleiche Filter wie die Mitgliederliste (in der Sitzung gemerkt)
$gemerkt = $_SESSION['mitglieder_filter'] ?? [];
$filter = ['mitgliedsart' => $gemerkt['mitgliedsart'] ?? 'mitglieder', 'ortsteil' => $gemerkt['ortsteil'] ?? ''];
if (($gemerkt['register'] ?? '') !== '') $filter['register'] = $gemerkt['register'];

$mitglieder = (new Mitglied())->getAll($filter);
Protokoll::ereignis('export', 'Mitgliederliste exportiert (' . count($mitglieder) . ' Personen)');

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="mitglieder_' . date('Y-m-d') . '.csv"');
header('Cache-Control: private, no-store');
echo MitgliederImport::csv($mitglieder);
