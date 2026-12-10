<?php if ( ! defined('_VALID_BBC')) exit('No direct script access allowed');

class excel
{
	private $sheetsData = [];
	private $zipPath = null;
	private $readSheetNumber = 1;
	private $startRow = 1;

	/**
	 * Membuat data multi-sheet: ['users' => [[...], [...]], 'other' => [[...]]]
	 */
	public function create(array $sheetsData)
	{
		$this->sheetsData = $sheetsData;
		return $this;
	}

	/**
	 * Menyimpan file .xlsx asli menggunakan ZipArchive
	 */
	public function save($filePath)
	{
		if (empty($this->sheetsData)) {
			throw new RuntimeException('Data kosong. Panggil create() terlebih dahulu.');
		}

		if (!class_exists('ZipArchive')) {
			throw new RuntimeException('Ekstensi PHP ZipArchive tidak aktif di server.');
		}

		$dir = dirname($filePath);
		if (!is_dir($dir)) {
			mkdir($dir, 0775, true);
		}

		$zip = new ZipArchive();
		if ($zip->open($filePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
			throw new RuntimeException("Gagal membuat file ZIP: {$filePath}");
		}

		$sheetNames = [];
		$index = 1;
		foreach ($this->sheetsData as $title => $rows) {
			$cleanTitle = substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '_', (string) $title), 0, 31);
			$sheetNames[$index] = $cleanTitle !== '' ? $cleanTitle : 'Sheet' . $index;
			$zip->addFromString("xl/worksheets/sheet{$index}.xml", $this->buildWorksheetXml($rows));
			$index++;
		}

		$zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml(count($sheetNames)));
		$zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
		$zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml($sheetNames));
		$zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml(count($sheetNames)));
		$zip->addFromString('xl/styles.xml', $this->buildStylesXml());

		return $zip->close();
	}

	/**
	 * Download file .xlsx ke browser
	 */
	public function download($filename = '')
	{
		if (empty($filename)) {
			$filename = 'Excel-'.date('Y-m-d').'.xlsx';
		}
		if (empty($this->sheetsData)) {
			throw new RuntimeException('Data kosong. Panggil create() terlebih dahulu.');
		}

		if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'xlsx') {
			$filename .= '.xlsx';
		}

		$tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_');
		$this->save($tmpFile);

		if (ob_get_length()) {
			ob_end_clean();
		}

		header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
		header('Content-Length: ' . filesize($tmpFile));
		header('Cache-Control: max-age=0');

		readfile($tmpFile);
		@unlink($tmpFile);
		exit;
	}

	/**
	 * Membuka file .xlsx untuk dibaca
	 */
	public function read($filePath)
	{
		if (!file_exists($filePath)) {
			throw new RuntimeException("File tidak ditemukan: {$filePath}");
		}

		$this->zipPath = $filePath;
		$this->readSheetNumber = 1;
		$this->startRow = 1;
		return $this;
	}

	/**
	 * Pilih nomor sheet mulai dari 1 (contoh: sheet(2))
	 */
	public function sheet($sheetNumber)
	{
		$this->readSheetNumber = max(1, (int) $sheetNumber);
		$this->startRow = 1;
		return $this;
	}

	/**
	 * Tentukan nomor baris awal pembacaan (mulai dari 1)
	 */
	public function row($rowNumber)
	{
		$this->startRow = max(1, (int) $rowNumber);
		return $this;
	}

	/**
	 * Mengambil data sheet mulai dari $startRow menjadi [baris => ['A' => ..., 'B' => ...]]
	 */
	public function fetch()
	{
		if (!$this->zipPath) {
			return [];
		}

		$zip = new ZipArchive();
		if ($zip->open($this->zipPath) !== true) {
			throw new RuntimeException("Gagal membuka file: {$this->zipPath}");
		}

		$sharedStrings = [];
		$sharedXmlStr = $zip->getFromName('xl/sharedStrings.xml');
		if ($sharedXmlStr !== false) {
			$sharedXml = simplexml_load_string($sharedXmlStr);
			if ($sharedXml) {
				foreach ($sharedXml->si as $si) {
					if (isset($si->t)) {
						$sharedStrings[] = (string) $si->t;
					} else {
						$text = '';
						foreach ($si->r as $run) {
							$text .= (string) $run->t;
						}
						$sharedStrings[] = $text;
					}
				}
			}
		}

		$sheetXmlStr = $zip->getFromName("xl/worksheets/sheet{$this->readSheetNumber}.xml");
		$zip->close();

		if ($sheetXmlStr === false) {
			throw new OutOfBoundsException("Sheet ke-{$this->readSheetNumber} tidak ditemukan.");
		}

		$sheetXml = simplexml_load_string($sheetXmlStr);
		$result = [];

		$startRow = $this->startRow;
		$this->startRow = 1;

		if (!$sheetXml || !isset($sheetXml->sheetData->row)) {
			return $result;
		}

		foreach ($sheetXml->sheetData->row as $row) {
			$rowNum = (int) $row['r'];

			if ($rowNum < $startRow) {
				continue;
			}

			$rowData = [];

			foreach ($row->c as $cell) {
				$ref = (string) $cell['r'];
				$colLetter = preg_replace('/\d+/', '', $ref);
				$type = (string) $cell['t'];

				$val = isset($cell->v) ? (string) $cell->v : '';
				if ($type === 's') {
					$val = isset($sharedStrings[(int) $val]) ? $sharedStrings[(int) $val] : '';
				} elseif ($type === 'inlineStr' && isset($cell->is->t)) {
					$val = (string) $cell->is->t;
				}

				if ($type !== 's' && $type !== 'inlineStr' && is_numeric($val)) {
					$val = strpos($val, '.') !== false ? (float) $val : (int) $val;
				}

				$rowData[$colLetter] = $val;
			}

			$result[$rowNum] = $rowData;
		}

		return $result;
	}

	private function colLetter($index)
	{
		$index = (int) $index;
		$letter = '';
		while ($index > 0) {
			$mod = ($index - 1) % 26;
			$letter = chr(65 + $mod) . $letter;
			$index = (int) (($index - 1) / 26);
		}
		return $letter;
	}

	private function esc($value)
	{
		return htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
	}

	private function buildWorksheetXml(array $rows)
	{
		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

		$r = 1;
		foreach ($rows as $row) {
			$xml .= '<row r="' . $r . '">';
			$c = 1;
			foreach ($row as $cellVal) {
				$ref = $this->colLetter($c) . $r;
				if (is_int($cellVal) || is_float($cellVal) || (is_string($cellVal) && preg_match('/^-?\d+(\.\d+)?$/', $cellVal))) {
					$xml .= '<c r="' . $ref . '"><v>' . $this->esc($cellVal) . '</v></c>';
				} else {
					$xml .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . $this->esc($cellVal) . '</t></is></c>';
				}
				$c++;
			}
			$xml .= '</row>';
			$r++;
		}

		$xml .= '</sheetData></worksheet>';
		return $xml;
	}

	private function buildContentTypesXml($sheetCount)
	{
		$overrides = '';
		for ($i = 1; $i <= $sheetCount; $i++) {
			$overrides .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
		}

		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
			. $overrides
			. '</Types>';
	}

	private function buildRootRelsXml()
	{
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '</Relationships>';
	}

	private function buildWorkbookXml(array $sheetNames)
	{
		$sheetsXml = '';
		foreach ($sheetNames as $i => $name) {
			$sheetsXml .= '<sheet name="' . $this->esc($name) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
		}

		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets>' . $sheetsXml . '</sheets>'
			. '</workbook>';
	}

	private function buildWorkbookRelsXml($sheetCount)
	{
		$rels = '';
		for ($i = 1; $i <= $sheetCount; $i++) {
			$rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
		}
		$stylesId = $sheetCount + 1;
		$rels .= '<Relationship Id="rId' . $stylesId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. $rels
			. '</Relationships>';
	}

	private function buildStylesXml()
	{
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
			. '<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
			. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
			. '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellXfs>'
			. '</styleSheet>';
	}
}

/*
///////////////////////
// CREATE FILES
///////////////////////
$data = array(
	'users' => array(
		array('No','First Name','Last Name'),
		array('1','Danang','Widiantoro'),
		array('2','Malaquina','Widiantoro')
		),
	'other' => array(
		array('No','firstname','lastname','status'),
		array('1','Malaquina Aurelia','Widiantoro','Daughter'),
		array('2','Umi','Wafifah','Mommy'),
		array('3','Ichsaniar Bakti','Putra','Pakde')
		)
	);

_lib('excel')->create($data)->download('family.xlsx');									// .xls || .xlsx
_lib('excel')->create($data)->save(_ROOT.'images/cache/family.xlsx');		// .xls || .xlsx
			## OR ##
$obj = _lib('excel');
$obj->create($data);
$obj->download('family.xlsx');														// .xls || .xlsx
$obj->save(_ROOT.'images/cache/family.xlsx');							// .xls || .xlsx

///////////////////////
// READING FILE
///////////////////////
$output = _lib('excel')->read(_ROOT.'images/cache/family.xlsx')->sheet(2)->fetch();
$output =
Array
(
    [1] => Array
        (
            [A] => No
            [B] => firstname
            [C] => lastname
            [D] => status
        )
    [2] => Array
        (
            [A] => 1
            [B] => Malaquina Aurelia
            [C] => Widiantoro
            [D] => Daughter
        )
    [3] => Array
        (
            [A] => 2
            [B] => Umi
            [C] => Wafifah
            [D] => Mommy
        )
    [4] => Array
        (
            [A] => 3
            [B] => Ichsaniar Bakti
            [C] => Putra
            [D] => Pakde
        )
)

*/