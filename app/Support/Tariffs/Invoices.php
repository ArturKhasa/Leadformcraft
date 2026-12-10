<?php

namespace App\Support\Tariffs;

use App\Models\Payment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use NumberFormatter;

/**
 * Счёт на оплату тарифа для юрлиц и ИП: номер, реквизиты и сумма прописью.
 */
final class Invoices
{
    /** Счета датируются по московскому времени. */
    private const string TIMEZONE = 'Europe/Moscow';

    /**
     * Счета выставляются, когда в .env заданы реквизиты получателя.
     */
    public function isEnabled(): bool
    {
        return filled(config('tariffs.invoice.account')) && filled(config('tariffs.invoice.name'));
    }

    /**
     * Присваивает запросу следующий номер счёта и запоминает реквизиты покупателя.
     * Вызывать вне транзакции: номер берётся по уже сохранённым счетам.
     *
     * @param  array{name: string, inn: string, kpp?: string|null, address?: string|null}  $buyer
     */
    public function issue(Payment $payment, array $buyer): Payment
    {
        $buyer = array_filter([
            'name' => trim($buyer['name']),
            'inn' => $buyer['inn'],
            'kpp' => $buyer['kpp'] ?? null,
            'address' => trim($buyer['address'] ?? ''),
        ], filled(...));

        Cache::lock('tariffs:invoice-number', 10)->block(5, function () use ($payment, $buyer): void {
            $payment->update([
                'invoice_number' => (int) Payment::query()->max('invoice_number') + 1,
                'buyer' => $buyer,
            ]);
        });

        $payment->workspace->update(['billing_details' => $buyer]);

        return $payment;
    }

    /**
     * Всё, что печатается в счёте.
     *
     * @return array{
     *     number: string, date: string, shortDate: string, seller: string, buyer: string,
     *     recipient: array{name: string, inn: string, bank: string, bik: string, correspondentAccount: string, account: string},
     *     item: string, vat: string, amount: string, amountInWords: string,
     * }
     */
    public function data(Payment $payment): array
    {
        $seller = config('tariffs.invoice');
        $buyer = $payment->buyer;
        $date = $payment->created_at->timezone(self::TIMEZONE)->locale('ru');

        return [
            'number' => $payment->invoiceLabel(),
            'date' => $date->translatedFormat('j F Y').' г.',
            'shortDate' => $date->format('d.m.Y'),
            'seller' => implode(', ', array_filter([$seller['name'], 'ИНН '.$seller['inn'], $seller['address']])),
            'buyer' => implode(', ', array_filter([
                $buyer['name'],
                'ИНН '.$buyer['inn'],
                isset($buyer['kpp']) ? 'КПП '.$buyer['kpp'] : null,
                $buyer['address'] ?? null,
            ])),
            'recipient' => [
                'name' => $seller['name'],
                'inn' => $seller['inn'],
                'bank' => $seller['bank'],
                'bik' => $seller['bik'],
                'correspondentAccount' => $seller['correspondent_account'],
                'account' => $seller['account'],
            ],
            'item' => $seller['item'],
            'vat' => $seller['vat'],
            'amount' => number_format($payment->amount, 2, ',', ' '),
            'amountInWords' => $this->amountInWords($payment->amount),
        ];
    }

    /**
     * «Одиннадцать тысяч рублей».
     */
    public function amountInWords(int $rubles): string
    {
        $words = (new NumberFormatter('ru', NumberFormatter::SPELLOUT))->format($rubles);
        $mod10 = $rubles % 10;
        $mod100 = $rubles % 100;

        $currency = match (true) {
            $mod10 === 1 && $mod100 !== 11 => 'рубль',
            $mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14) => 'рубля',
            default => 'рублей',
        };

        return Str::ucfirst("{$words} {$currency}");
    }
}
