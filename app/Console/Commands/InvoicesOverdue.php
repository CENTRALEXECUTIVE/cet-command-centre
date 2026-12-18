<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\WatchdogEvent;
use App\Services\Watchdog\AdminAlerts;
use Illuminate\Console\Command;

/**
 * Overdue account invoices (directors, 18 Dec 2026). Daily: an invoice that passes its
 * due date turns "overdue" and the OFFICE is alerted once. Mondays: one reminder listing
 * everything still overdue. The customer is never contacted by this: chasing is done by hand.
 */
class InvoicesOverdue extends Command
{
    protected $signature = 'cet:invoices-overdue';

    protected $description = 'Flag account invoices past their due date and remind the office';

    public function handle(AdminAlerts $alerts): int
    {
        $newly = Invoice::with('corporateAccount')->where('status', 'issued')
            ->whereNotNull('due_at')->whereDate('due_at', '<', now()->toDateString())->get();

        foreach ($newly as $inv) {
            $inv->update(['status' => 'overdue']);
            $title = '🧾 Invoice overdue — '.($inv->corporateAccount?->name ?? 'account');
            $body = $inv->invoice_number.' · £'.number_format((float) $inv->total, 2).' was due '.$inv->due_at->format('D j M')
                .'. Chase it, then tap Mark paid when it arrives.';
            WatchdogEvent::log('invoice_overdue', $title, 'warning', null, null, $body);
            $alerts->notifyLink('invoice_overdue', $title, $body, 'warning', route('invoices.index', ['show' => 'overdue']));
        }

        $summary = 0;
        if (now(config('app.timezone'))->isMonday()) {
            $open = Invoice::overdue()->with('corporateAccount')->orderBy('due_at')->get()->reject(fn ($i) => $newly->contains('id', $i->id));
            if ($open->isNotEmpty()) {
                $summary = $open->count();
                $title = '🧾 '.$summary.' account invoice'.($summary === 1 ? '' : 's').' still overdue — £'.number_format((float) $open->sum('total'), 2);
                $body = $open->take(5)->map(fn ($i) => ($i->corporateAccount?->name ?? '?').' '.$i->invoice_number.' £'.number_format((float) $i->total, 2)
                    .' ('.$i->daysOverdue().' days)')->implode('; ').($summary > 5 ? '; …' : '');
                WatchdogEvent::log('invoice_overdue', $title, 'warning', null, null, $body);
                $alerts->notifyLink('invoice_overdue', $title, $body, 'warning', route('invoices.index', ['show' => 'overdue']));
            }
        }

        $this->info($newly->count().' newly overdue; '.($summary ? $summary.' in the Monday reminder' : 'no Monday reminder').'.');

        return self::SUCCESS;
    }
}
