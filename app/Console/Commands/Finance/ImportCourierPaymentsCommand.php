<?php

declare(strict_types=1);

namespace App\Console\Commands\Finance;

use App\Domain\Finance\Actions\ImportCourierSettlement;
use App\Domain\Finance\DTOs\SettlementLine;
use App\Domain\Finance\Enums\SettlementStatus;
use App\Domain\Finance\Exceptions\SettlementRefused;
use App\Domain\Fulfilment\Contracts\ReportsPayments;
use App\Domain\Fulfilment\DTOs\CourierPayment;
use App\Domain\Fulfilment\DTOs\CourierPaymentLine;
use App\Domain\Fulfilment\DTOs\KnownCourierPayments;
use App\Domain\Fulfilment\Services\CourierCircuitBreaker;
use App\Domain\Fulfilment\Services\CourierRegistry;
use App\Support\Logging\ExceptionContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fetches the COD payments couriers report through their published APIs and imports each as a
 * settlement (source `api`) for a person to review (§4.5). It BOOKS NOTHING: Reconcile stays a
 * human step. It sits here because it joins two domains that may not depend on each other:
 * Fulfilment's drivers (the calls) and Finance's import (the transaction, after the calls).
 *
 * One courier failing never stops the others. A payment with none of our parcels (sent from the
 * courier's own panel) is skipped, not imported as a page of unknown lines.
 */
final class ImportCourierPaymentsCommand extends Command
{
    protected $signature = 'toymart:couriers:import-payments {provider? : Only this courier code} {--days= : How far back to look}';

    protected $description = 'Import the COD payments couriers report through their APIs, for review';

    public function handle(CourierRegistry $registry, CourierCircuitBreaker $breaker, ImportCourierSettlement $import): int
    {
        $only = $this->argument('provider');
        $days = max(1, (int) ($this->option('days') ?? config('couriers.payment_import.days', 30)));
        $since = CarbonImmutable::now('Asia/Dhaka')->subDays($days)->startOfDay();
        $failed = false;

        foreach (DB::table('courier_providers')->orderBy('id')->pluck('id', 'code') as $code => $providerId) {
            $code = (string) $code;
            if ((is_string($only) && $only !== $code) || ! $registry->supports($code)) {
                continue;
            }
            $driver = $registry->for($code);
            if (! $driver instanceof ReportsPayments) {
                if ($only === $code) {
                    $this->warn("{$code}: its API does not report payment amounts. Upload the statement instead.");
                }

                continue;
            }
            if (! $driver->canReportPayments()) {
                $this->line("{$code}: not connected.");

                continue;
            }
            if ($breaker->isOpen($code)) {
                $this->warn("{$code}: skipped, the courier is not answering.");

                continue;
            }

            $imported = 0;
            try {
                foreach ($driver->paymentsSince($since, self::known((int) $providerId)) as $payment) {
                    $imported += $this->import($import, $code, (int) $providerId, $payment) ? 1 : 0;
                }
                $breaker->recordSuccess($code);
            } catch (Throwable $e) {
                $failed = true;
                $breaker->recordFailure($code);
                Log::warning('courier.payments.import_failed', ['provider' => $code, ...ExceptionContext::of($e)]);
                $this->error("{$code}: ".ExceptionContext::message($e));
            }
            $this->info("{$code}: {$imported} payment(s) imported for review.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function import(ImportCourierSettlement $import, string $code, int $providerId, CourierPayment $payment): bool
    {
        $consignments = array_map(static fn (CourierPaymentLine $l): string => $l->consignmentId, $payment->lines);
        if ($consignments === [] || ! DB::table('shipments')->where('provider_id', $providerId)->whereIn('consignment_id', $consignments)->exists()) {
            $this->line("{$code}: {$payment->reference} has none of our parcels, skipped.");

            return false;
        }

        $lines = [];
        foreach ($payment->lines as $i => $line) {
            $lines[] = new SettlementLine(
                lineNo: $i + 1,
                consignmentId: $line->consignmentId,
                codAmount: $line->collected,
                charges: $line->charge ?? Money::zero(),
                codFee: $line->codFee ?? Money::zero(),
                returnCharge: Money::zero(),
                chargesReported: $line->charge !== null && $line->codFee !== null,
            );
        }

        try {
            $import->handle($code, $payment->reference, $payment->paidOn, $lines, 'api', note: $payment->note, netReceived: $payment->total);
        } catch (SettlementRefused $e) {
            $this->line("{$code}: {$e->getMessage()}"); // someone imported it a moment ago

            return false;
        }

        return true;
    }

    /** A parcel only on a reconciled statement that excluded it may be paid later, so it is not "known". */
    private static function known(int $providerId): KnownCourierPayments
    {
        $references = DB::table('courier_settlements')->where('provider_id', $providerId)->pluck('reference')->all();
        $consignments = DB::table('courier_settlement_items as i')
            ->join('courier_settlements as s', 's.id', '=', 'i.settlement_id')
            ->where('s.provider_id', $providerId)
            ->whereNotNull('i.line_no')->whereNotNull('i.consignment_id')
            ->where(static fn ($q) => $q->whereNotNull('i.booked_at')->orWhere('s.status', '!=', SettlementStatus::Reconciled->value))
            ->distinct()->pluck('i.consignment_id')->all();

        return new KnownCourierPayments(array_values(array_map(strval(...), $references)), array_values(array_map(strval(...), $consignments)));
    }
}
