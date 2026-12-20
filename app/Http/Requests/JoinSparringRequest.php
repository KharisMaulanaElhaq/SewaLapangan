<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class JoinSparringRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'participant_name' => ['required', 'string', 'min:2', 'max:120'],
            'contact_phone' => ['required', 'string', 'min:8', 'max:30'],
            'message' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'participant_name.required' => 'Nama tim atau pemain wajib diisi.',
            'contact_phone.required' => 'Nomor WhatsApp/kontak wajib diisi.',
            'contact_phone.min' => 'Nomor kontak minimal 8 karakter.',
        ];
    }
}
