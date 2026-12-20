<?php

namespace App\Http\Requests;

use App\Models\SparringParticipant;
use Illuminate\Foundation\Http\FormRequest;

class DecideSparringParticipantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => [
                'required',
                'string',
                'in:'.SparringParticipant::STATUS_ACCEPTED.','.SparringParticipant::STATUS_REJECTED,
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => 'Keputusan status peserta wajib diisi.',
            'status.in' => 'Status keputusan harus ACCEPTED atau REJECTED.',
        ];
    }
}
