<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuizFolderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:80',
                Rule::unique('quiz_folders')->where(fn ($query) => $query->where('user_id', $this->user()?->id)),
            ],
        ];
    }

    /**
     * @return array{'name.required': string, 'name.max': string, 'name.unique': string}
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama folder tidak boleh kosong.',
            'name.max' => 'Nama folder paling panjang 80 karakter.',
            'name.unique' => 'Folder dengan nama ini sudah ada.',
        ];
    }
}
