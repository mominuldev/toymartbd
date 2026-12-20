<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Fulfilment\Models\Shipment;
use App\Domain\Invoicing\Services\CompanyDetails;
use App\Domain\Invoicing\Services\PrintSettings;
use App\Domain\Ordering\Models\Order;
use App\Support\MpdfCache;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/**
 * Renders resources/views/labels/courier.blade.php — one courier parcel label per page, on the
 * size chosen in Settings › Invoices, receipts & labels › Courier labels (100 × 150 mm, the
 * common 4 × 6 in thermal, by default). Used for an order before it is booked (our order number
 * as the barcode, the amount still due as the COD) and for a booked shipment (the courier's
 * consignment id as the barcode, the shipment's own COD). mPDF with the embedded Hind Siliguri
 * font, as for invoices ({@see OrderInvoicePdf}: Bangla needs OpenType shaping). Code 128 only —
 * mPDF's QR type needs mpdf/qrcode, which is not installed.
 *
 * @internal
 */
final readonly class CourierLabelPdf
{
    /** Page size in mm per paper setting: [width, height]. */
    private const array SIZES = ['100x150' => [100, 150], '100x100' => [100, 100], '75x100' => [75, 100]];

    public function __construct(private PrintSettings $print, private CompanyDetails $company) {}

    /**
     * @param  list<array{order: Order, shipment: Shipment|null}>  $labels
     * @param  array<string, string|bool|null>|null  $settings  overrides the saved courier_label document (a preview)
     */
    public function render(array $labels, ?string $locale = null, ?array $settings = null): string
    {
        $settings ??= $this->print->courierLabel();
        $locale ??= $settings['language'] === 'bn' ? 'bn' : 'en';

        return MpdfCache::exclusive(fn (): string => $this->renderLocked($labels, $locale, $settings));
    }

    /**
     * @param  list<array{order: Order, shipment: Shipment|null}>  $labels
     * @param  array<string, string|bool|null>  $settings
     */
    private function renderLocked(array $labels, string $locale, array $settings): string
    {
        $defaults = (new ConfigVariables)->getDefaults();
        $fonts = (new FontVariables)->getDefaults();
        $size = self::SIZES[(string) $settings['paper']] ?? self::SIZES['100x150'];
        $small = $size[1] <= 100;

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $size,
            'margin_left' => $small ? 3 : 5,
            'margin_right' => $small ? 3 : 5,
            'margin_top' => $small ? 3 : 5,
            'margin_bottom' => $small ? 3 : 5,
            'tempDir' => MpdfCache::path(),
            'fontDir' => [...$defaults['fontDir'], resource_path('fonts/invoice')],
            'fontdata' => $fonts['fontdata'] + [
                OrderInvoicePdf::FONT => [
                    'R' => 'HindSiliguri-Regular.ttf',
                    'B' => 'HindSiliguri-SemiBold.ttf',
                    'useOTL' => 0xFF,
                ],
            ],
            'default_font' => OrderInvoicePdf::FONT,
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
        ]);
        $company = $this->company->snapshot();
        $mpdf->SetTitle((string) ($company['name_en'] ?? 'Smart Junior').' — courier labels');
        $mpdf->WriteHTML(view('labels.courier', [
            'labels' => $labels,
            'locale' => $locale,
            'settings' => $settings,
            'small' => $small,
            'shop' => (string) ($locale === 'bn' ? ($company['name_bn'] ?? $company['name_en']) : $company['name_en']),
            'hotline' => is_string($company['hotline'] ?? null) ? $company['hotline'] : null,
        ])->render());

        return $mpdf->Output('', 'S');
    }
}
