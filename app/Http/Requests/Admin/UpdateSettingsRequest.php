<?php

namespace App\Http\Requests\Admin;

use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && $user->can('settings.manage');
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        foreach ([Setting::KEY_PAGO_MOVIL_BANKS, Setting::KEY_CARD_BANKS, Setting::KEY_TRANSFER_BANKS] as $key) {
            if ($this->has($key) && is_array($this->input($key))) {
                /** @var array<int, mixed> $raw */
                $raw = $this->input($key);
                $updates[$key] = Setting::normalizeBankList($raw);
            }
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $methods = array_keys(Setting::availablePrintMethods());

        return [
            Setting::KEY_ISSUER_BUSINESS_NAME => ['required', 'string', 'max:255'],
            Setting::KEY_ISSUER_RIF => ['required', 'string', 'max:50'],
            Setting::KEY_ISSUER_ADDRESS => ['required', 'string', 'max:500'],
            Setting::KEY_ISSUER_PHONE => ['required', 'string', 'max:50'],
            Setting::KEY_FISCAL_MACHINE_SERIAL => ['required', 'string', 'max:100'],
            Setting::KEY_SENIAT_PROVIDENCE => ['required', 'string', 'max:255'],
            Setting::KEY_INVOICE_PRINT_METHOD => ['required', Rule::in($methods)],
            Setting::KEY_REPORT_PRINT_METHOD => ['required', Rule::in($methods)],
            Setting::KEY_PAGO_MOVIL_BANKS => ['nullable', 'array'],
            Setting::KEY_PAGO_MOVIL_BANKS.'.*' => ['required', 'string', 'max:120'],
            Setting::KEY_CARD_BANKS => ['nullable', 'array'],
            Setting::KEY_CARD_BANKS.'.*' => ['required', 'string', 'max:120'],
            Setting::KEY_TRANSFER_BANKS => ['nullable', 'array'],
            Setting::KEY_TRANSFER_BANKS.'.*' => ['required', 'string', 'max:120'],
        ];
    }
}
