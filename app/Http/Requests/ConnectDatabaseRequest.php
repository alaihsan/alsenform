<?php

namespace App\Http\Requests;

use App\Http\Controllers\InstallerController;
use App\Services\Installer;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ConnectDatabaseRequest extends FormRequest
{
    /**
     * Only who holds the setup code, and only while the application has no database: a server that
     * is being installed is never pointed at another one from outside.
     */
    public function authorize(Installer $installer): bool
    {
        return $installer->isSetupCode($this->input('kode')) && ! $installer->isDatabaseReady();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'host' => ['required', 'string', 'max:253', 'regex:/^[A-Za-z0-9_.:\/-]+$/D'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:63', 'regex:/^[A-Za-z0-9_-]+$/D'],
            'username' => ['required', 'string', 'max:63', 'not_regex:/[\x00-\x1F]/'],
            'password' => ['nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F]/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'host.*' => 'Isi alamat PostgreSQL, biasanya 127.0.0.1.',
            'port.*' => 'Port PostgreSQL biasanya 5432.',
            'database.*' => 'Nama database hanya berisi huruf, angka, garis bawah, atau tanda hubung.',
            'username.*' => 'Isi nama pengguna PostgreSQL.',
            'password.*' => 'Kata sandi ini tidak dapat dipakai.',
        ];
    }

    /**
     * There is no session to carry the errors back in, so the form is shown again right away.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(app(InstallerController::class)->databaseForm($this, $validator->errors(), 422));
    }
}
