<!DOCTYPE html>
<html lang="ru">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">

        <title>Счёт № {{ $invoice['number'] }} от {{ $invoice['shortDate'] }}</title>

        <link rel="icon" href="/favicon.svg" type="image/svg+xml">

        <style>
            @page { size: A4; margin: 15mm; }

            * { box-sizing: border-box; }

            body {
                margin: 0;
                background: #f1f1f4;
                color: #000;
                font: 13px/1.3 Verdana, "DejaVu Sans", Arial, sans-serif;
            }

            .toolbar {
                display: flex;
                flex-wrap: wrap;
                gap: 12px;
                align-items: center;
                justify-content: center;
                padding: 14px 16px;
                background: #fff;
                border-bottom: 1px solid #d9d9e0;
                font-size: 14px;
            }

            .toolbar button {
                padding: 9px 18px;
                border: 0;
                border-radius: 6px;
                background: #6b2ee5;
                color: #fff;
                font: inherit;
                font-weight: 600;
                cursor: pointer;
            }

            .sheet {
                width: 210mm;
                max-width: 100%;
                min-height: 297mm;
                margin: 16px auto;
                padding: 15mm;
                background: #fff;
                box-shadow: 0 1px 4px rgb(0 0 0 / 15%);
            }

            table { width: 100%; border-collapse: collapse; }

            .bank td {
                padding: 2px 8px;
                border: 1px solid #000;
                vertical-align: top;
            }

            .bank .label { padding-top: 14px; }

            h1 {
                margin: 28px 0 10px;
                padding-bottom: 10px;
                border-bottom: 2px solid #000;
                font-size: 20px;
            }

            .party { margin: 0 0 22px; }
            .party td { padding: 0; vertical-align: top; }
            .party td:first-child { width: 95px; }
            .party td:last-child { font-weight: 700; }

            .items th,
            .items td {
                padding: 3px 6px;
                border: 1px solid #000;
                font-size: 11px;
            }

            .items th { border-width: 2px 1px; font-size: 12px; }
            .items tr > :first-child { border-left-width: 2px; }
            .items tr > :last-child { border-right-width: 2px; }
            .items tbody tr:last-child td { border-bottom-width: 2px; }
            .items .center { text-align: center; }
            .items .number { text-align: right; white-space: nowrap; }

            .total {
                display: flex;
                justify-content: space-between;
                gap: 16px;
                margin-top: 4px;
            }

            .total strong { margin-left: 60px; }

            .words {
                margin: 6px 0 0;
                padding-bottom: 12px;
                border-bottom: 2px solid #000;
                font-weight: 700;
            }

            .purpose { margin: 12px 0 0; font-size: 12px; }

            .signatures {
                display: flex;
                justify-content: space-around;
                margin-top: 70px;
                font-weight: 700;
                font-size: 12px;
            }

            .signatures span::after {
                content: "";
                display: inline-block;
                width: 110px;
                margin-left: 4px;
                border-bottom: 1px solid #000;
            }

            @media print {
                body { background: none; }
                .toolbar { display: none; }
                .sheet { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
            }
        </style>
    </head>
    <body>
        <div class="toolbar">
            <span>Чтобы получить PDF, нажмите кнопку и выберите «Сохранить как PDF».</span>
            <button type="button" onclick="window.print()">Скачать или распечатать</button>
        </div>

        <main class="sheet">
            <table class="bank">
                <tr>
                    <td colspan="2" rowspan="2" style="width: 56%">
                        {{ $invoice['recipient']['bank'] }}
                        <div class="label">Банк получателя</div>
                    </td>
                    <td style="width: 13%">БИК</td>
                    <td rowspan="2">
                        {{ $invoice['recipient']['bik'] }}<br>
                        {{ $invoice['recipient']['correspondentAccount'] }}
                    </td>
                </tr>
                <tr>
                    <td>Сч. №</td>
                </tr>
                <tr>
                    <td style="width: 28%">ИНН&nbsp;&nbsp;&nbsp;{{ $invoice['recipient']['inn'] }}</td>
                    <td></td>
                    <td rowspan="2">Сч. №</td>
                    <td rowspan="2">{{ $invoice['recipient']['account'] }}</td>
                </tr>
                <tr>
                    <td colspan="2">
                        {{ $invoice['recipient']['name'] }}
                        <div class="label">Получатель</div>
                    </td>
                </tr>
            </table>

            <h1>Счет на оплату № {{ $invoice['number'] }} от {{ $invoice['date'] }}</h1>

            <table class="party">
                <tr>
                    <td>Поставщик:</td>
                    <td>{{ $invoice['seller'] }}</td>
                </tr>
            </table>

            <table class="party">
                <tr>
                    <td>Покупатель:</td>
                    <td>{{ $invoice['buyer'] }}</td>
                </tr>
            </table>

            <table class="items">
                <thead>
                    <tr>
                        <th style="width: 5%">№</th>
                        <th>Товары (работы, услуги)</th>
                        <th style="width: 9%; white-space: nowrap">кол-во</th>
                        <th style="width: 7%">Ед.</th>
                        <th style="width: 9%">НДС</th>
                        <th style="width: 14%">Цена</th>
                        <th style="width: 14%">Сумма</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="center">1</td>
                        <td>{{ $invoice['item'] }}</td>
                        <td class="center">1</td>
                        <td class="center">шт</td>
                        <td class="center">{{ $invoice['vat'] }}</td>
                        <td class="number">{{ $invoice['amount'] }}</td>
                        <td class="number">{{ $invoice['amount'] }}</td>
                    </tr>
                </tbody>
            </table>

            <div class="total">
                <span>Всего наименований на сумму {{ $invoice['amount'] }} руб.</span>
                <b>Итого к оплате: <strong>{{ $invoice['amount'] }}</strong></b>
            </div>
            <p class="words">{{ $invoice['amountInWords'] }}</p>

            <p class="purpose">
                Назначение платежа: Оплата по счету № {{ $invoice['number'] }} от {{ $invoice['shortDate'] }}. {{ $invoice['vat'] }}.
            </p>

            <div class="signatures">
                <span>Руководитель</span>
                <span>Бухгалтер</span>
            </div>
        </main>
    </body>
</html>
