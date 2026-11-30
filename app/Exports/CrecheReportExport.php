<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Export Excel d'un rapport de la crèche (voir CrecheReportService) : en-têtes, lignes, totaux. */
class CrecheReportExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    public function __construct(private array $report) {}

    public function array(): array
    {
        return $this->report['totals'] ? [...$this->report['rows'], $this->report['totals']] : $this->report['rows'];
    }

    public function headings(): array
    {
        return $this->report['headings'];
    }

    public function title(): string
    {
        return mb_substr(explode(' — ', $this->report['title'])[0], 0, 31);
    }

    public function styles(Worksheet $sheet): array
    {
        $styles = [1 => ['font' => ['bold' => true]]];
        if ($this->report['totals']) {
            $styles[count($this->report['rows']) + 2] = ['font' => ['bold' => true]];
        }

        return $styles;
    }
}
