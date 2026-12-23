<?php

namespace App\Http\Requests;

use App\Http\Controllers\InstallerController;
use App\Http\Requests\Concerns\ValidatesPublicAddress;
use App\Services\Installer;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rules\Password;

class InstallRequest extends FormRequest
{
    use ValidatesPublicAddress;

    /**
     * Only who holds the setup code. It also stands in for the CSRF token: there is no session yet.
     */
    public function authorize(Installer $installer): bool
    {
        return $installer->isSetupCode($this->input('kode'));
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
        return [
            'school' => ['required', 'string', 'max:150'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255', Password::defaults()],
            ...$this->publicAddressRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'school.required' => 'Isi nama sekolah.',
            'name.required' => 'Isi nama Anda.',
            'email.required' => 'Isi email untuk masuk.',
            'email.email' => 'Tulis email yang benar, misalnya admin@sekolah.sch.id.',
            'email.lowercase' => 'Tulis email dengan huruf kecil.',
            'password.required' => 'Buat kata sandi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            ...$this->publicAddressMessages(),
        ];
    }

    /**
     * There is no session to carry the errors back in, so the form is shown again right away.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(app(InstallerController::class)->form($this, $validator->errors(), 422));
    }
}
