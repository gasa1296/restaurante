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
        ];
    }
}
