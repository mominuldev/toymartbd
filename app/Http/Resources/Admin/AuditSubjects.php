<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customer\Models\Customer;
use App\Domain\Finance\Models\CapitalEntry;
use App\Domain\Finance\Models\CapitalHolder;
use App\Domain\Fulfilment\Models\CourierProvider;
use App\Domain\Fulfilment\Models\Shipment;
use App\Domain\Marketing\Models\AdSpend;
use App\Domain\Payment\Models\Refund;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Reporting\Models\ReportScheduleRun;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Names what each audit row is about, for a whole page at once: one query per subject type,
 * never one per row (lazy loading is off in tests). A subject deleted since keeps its type and
 * id with a null label; a row with no model (messaging or tracking settings) has no subject.
 *
 * Labels are names and numbers only — a variant's product and option, a person's name, an
 * order number — never a phone, an email address or an amount.
 */
final class AuditSubjects
{
    /** model_type → the short `type` the API shows. */
    private const array TYPES = [
        Product::class => 'product',
        ProductVariant::class => 'variant',
        Brand::class => 'brand',
        Category::class => 'category',
        User::class => 'user',
        Role::class => 'role',
        Refund::class => 'refund',
        Shipment::class => 'shipment',
        CourierProvider::class => 'courier',
        ReportScheduleRun::class => 'report_run',
        CapitalEntry::class => 'capital_entry',
        CapitalHolder::class => 'capital_holder',
        AdSpend::class => 'ad_spend',
        Customer::class => 'customer',
        SupplierPayment::class => 'supplier_payment',
    ];

    /** @var array<string, array<int, string>> type → id → label */
    private array $labels = [];

    /** @param  iterable<AuditSensitive>  $rows */
    public static function resolve(iterable $rows): self
    {
        $ids = [];
        foreach ($rows as $row) {
            $type = self::typeOf($row->model_type);
            if ($type !== null && $row->model_id !== null) {
                $ids[$type][$row->model_id] = $row->model_id;
            }
        }

        $self = new self;
        foreach ($ids as $type => $set) {
            $self->labels[$type] = $self->load($type, array_values($set));
        }

        return $self;
    }

    public function entry(AuditSensitive $row): AuditEntry
    {
        return new AuditEntry($row, $this->subject($row));
    }

    /** @return array{type: string, id: int|null, label: string|null}|null */
    private function subject(AuditSensitive $row): ?array
    {
        if ($row->model_type === null) {
            return null;
        }
        $type = self::typeOf($row->model_type) ?? 'other';
        $id = $row->model_id;

        // The product, brand or category is gone by definition: the row itself keeps its name.
        if (in_array($row->action, [AuditAction::ProductDeleted, AuditAction::BrandDeleted, AuditAction::CategoryDeleted], true)) {
            return ['type' => $type, 'id' => $id, 'label' => is_string($row->before['name'] ?? null) ? $row->before['name'] : null];
        }

        return ['type' => $type, 'id' => $id, 'label' => $id === null ? null : ($this->labels[$type][$id] ?? null)];
    }

    private static function typeOf(?string $modelType): ?string
    {
        if ($modelType === null) {
            return null;
        }
        if (isset(self::TYPES[$modelType])) {
            return self::TYPES[$modelType];
        }
        // A morph-map alias, should one be registered later.
        foreach (self::TYPES as $class => $type) {
            if ((new $class)->getMorphClass() === $modelType) {
                return $type;
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function load(string $type, array $ids): array
    {
        $labels = [];

        switch ($type) {
            case 'variant':
                foreach (ProductVariant::query()->with('product:id,name')->whereIn('id', $ids)->get(['id', 'product_id', 'sku', 'name']) as $variant) {
                    $option = $variant->name ?? $variant->sku;
                    $labels[$variant->id] = $variant->product->name.' / '.$option;
                }
                break;
            case 'user':
                $labels = User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
                break;
            case 'role':
                // The role key; the screen shows its translated name (`role.*`).
                $labels = Role::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
                break;
            case 'refund':
                // No refund number exists; a refund is known by its order.
                $labels = DB::table('refunds')->join('orders', 'orders.id', '=', 'refunds.order_id')
                    ->whereIn('refunds.id', $ids)->pluck('orders.number', 'refunds.id')->all();
                break;
            case 'shipment':
                $labels = Shipment::query()->whereIn('id', $ids)->pluck('number', 'id')->all();
                break;
            case 'courier':
                $labels = CourierProvider::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
                break;
            case 'report_run':
                $labels = DB::table('report_schedule_runs')->join('report_schedules', 'report_schedules.id', '=', 'report_schedule_runs.report_schedule_id')
                    ->whereIn('report_schedule_runs.id', $ids)->pluck('report_schedules.name', 'report_schedule_runs.id')->all();
                break;
            case 'capital_entry':
                // An entry is known by its holder — never by its amount.
                $labels = DB::table('capital_entries')->join('capital_holders', 'capital_holders.id', '=', 'capital_entries.holder_id')
                    ->whereIn('capital_entries.id', $ids)->pluck('capital_holders.name', 'capital_entries.id')->all();
                break;
            case 'capital_holder':
                $labels = CapitalHolder::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
                break;
            case 'ad_spend':
                // Known by its campaign — never by its amount. A deleted row has no label.
                $labels = AdSpend::query()->whereIn('id', $ids)->pluck('campaign', 'id')->all();
                break;
            case 'customer':
                // A loyalty adjustment (B · 51): known by the customer's name — never the phone.
                $labels = Customer::withTrashed()->whereIn('id', $ids)->pluck('name', 'id')->all();
                break;
            case 'supplier_payment':
                // A supplier payment is known by its supplier — never by its amount.
                $labels = DB::table('supplier_payments')->join('suppliers', 'suppliers.id', '=', 'supplier_payments.supplier_id')
                    ->whereIn('supplier_payments.id', $ids)->pluck('suppliers.name', 'supplier_payments.id')->all();
                break;
        }

        /** @var array<int, string> */
        return array_map(static fn (mixed $label): string => (string) $label, $labels);
    }
}
