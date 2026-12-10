<?php

namespace App\Support\Tariffs;

use Illuminate\Support\Facades\Http;

/**
 * Реквизиты организации или ИП по ИНН из DaData — чтобы плательщик не вводил их в счёт руками.
 */
final class CompanyLookup
{
    /**
     * Без ключа DaData реквизиты в счёт вводятся вручную.
     */
    public function isEnabled(): bool
    {
        return filled(config('services.dadata.token'));
    }

    /**
     * @return array{name: string, inn: string, kpp: string|null, address: string|null}|null Null — по такому ИНН никого нет.
     */
    public function find(string $inn): ?array
    {
        $company = Http::baseUrl(config('services.dadata.api_url'))
            ->withHeaders(['Authorization' => 'Token '.config('services.dadata.token')])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(3)
            ->timeout(7)
            ->post('findById/party', ['query' => $inn, 'count' => 1, 'branch_type' => 'MAIN'])
            ->throw()
            ->json('suggestions.0');

        $name = $company['data']['name']['short_with_opf'] ?? $company['value'] ?? null;

        if (blank($name)) {
            return null;
        }

        return [
            'name' => $name,
            'inn' => $company['data']['inn'] ?? $inn,
            'kpp' => $company['data']['kpp'] ?? null,
            'address' => $company['data']['address']['unrestricted_value'] ?? $company['data']['address']['value'] ?? null,
        ];
    }
}
