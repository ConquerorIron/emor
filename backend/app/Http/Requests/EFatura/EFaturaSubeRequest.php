<?php

declare(strict_types=1);

namespace App\Http\Requests\EFatura;

use App\Services\Entegrator\EFaturaSubesi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tüm Faturalar'da şubeyi elle seçme; `null` elle seçimi kaldırır (şube yine
 * alıcı PK'sından hesaplanır). Yetki rota middleware'indedir
 * (`can:tum_faturalar.sube`).
 */
final class EFaturaSubeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'sube' => ['present', 'nullable', 'string', Rule::in(EFaturaSubesi::SUBELER)],
        ];
    }

    public function sube(): ?string
    {
        $sube = $this->validated('sube');

        return is_string($sube) ? $sube : null;
    }
}
