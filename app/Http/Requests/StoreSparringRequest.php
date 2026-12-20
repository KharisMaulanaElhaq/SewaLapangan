<?php

namespace App\Http\Requests;

use App\Models\SparringPost;
use Illuminate\Foundation\Http\FormRequest;

class StoreSparringRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'match_type' => ['required', 'string', 'in:'.implode(',', SparringPost::ALLOWED_MATCH_TYPES)],
            'skill_level' => ['required', 'string', 'in:'.implode(',', SparringPost::ALLOWED_SKILL_LEVELS)],
            'needed_slots' => ['required', 'integer', 'min:1', 'max:50'],
            'cost_per_slot' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Judul undangan sparring wajib diisi.',
            'match_type.required' => 'Tipe pertandingan (sparring_team atau open_play) wajib dipilih.',
            'match_type.in' => 'Tipe pertandingan harus sparring_team atau open_play.',
            'skill_level.required' => 'Level kemampuan wajib dipilih.',
            'skill_level.in' => 'Level kemampuan harus beginner, intermediate, advanced, atau all.',
            'needed_slots.required' => 'Jumlah slot lawan/pemain yang dibutuhkan wajib diisi.',
            'needed_slots.min' => 'Minimal dibutuhkan 1 slot lawan/pemain.',
            'cost_per_slot.numeric' => 'Biaya patungan per slot harus berupa angka.',
        ];
    }
}
