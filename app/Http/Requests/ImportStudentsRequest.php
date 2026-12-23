<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ImportStudentsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('teacher-or-admin');
    }

    /**
     * Get the validation rules that apply to the request: a file or pasted text to preview, or the
     * rows of the preview to save.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['nullable', 'file', 'mimes:csv,txt', 'max:5120'],
            'text' => ['nullable', 'string', 'max:500000'],
            'dry_run' => ['nullable', 'boolean'],
            'students' => ['sometimes', 'required', 'array', 'list', 'max:5000'],
            'students.*' => ['required', 'array'],
            'students.*.nis' => ['required', 'string', 'max:50'],
            'students.*.name' => ['required', 'string', 'max:255'],
            'students.*.kelas' => ['nullable', 'string', 'max:50'],
            'students.*.email' => ['nullable', 'string', 'email', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'students.max' => 'Paling banyak 5.000 siswa sekali impor. Bagi datanya menjadi beberapa bagian.',
            'students.*.nis.required' => 'Baris :position tidak memiliki NIS.',
            'students.*.name.required' => 'Baris :position tidak memiliki nama.',
            'students.*.email.email' => 'Email di baris :position tidak valid.',
        ];
    }
}
