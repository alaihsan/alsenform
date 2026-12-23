<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Concerns\ValidatesPublicAddress;
use Illuminate\Foundation\Http\FormRequest;

class UpdateServerAddressRequest extends FormRequest
{
    use ValidatesPublicAddress;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $this->preparePublicAddress();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->publicAddressRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->publicAddressMessages();
    }
}
