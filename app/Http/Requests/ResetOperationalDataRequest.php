<?php

namespace App\Http\Requests;

use App\Services\DatabaseResetService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class ResetOperationalDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check() && Auth::user()?->hasRole('super_admin');
    }

    protected function redirectTo(): string
    {
        return route('application-configuration.index', ['tab' => 'maintenance']);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'paroisse_id' => ['nullable', 'integer', 'exists:paroisses,id'],
            'password' => ['required', 'current_password'],
            'confirmation' => ['required', 'in:'.DatabaseResetService::CONFIRMATION_PHRASE],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'paroisse_id.exists' => 'La paroisse choisie n\'existe pas.',
            'password.required' => 'Saisissez votre mot de passe pour confirmer.',
            'password.current_password' => 'Le mot de passe est incorrect.',
            'confirmation.required' => 'Saisissez la phrase de confirmation.',
            'confirmation.in' => 'La phrase de confirmation doit être exactement « '.DatabaseResetService::CONFIRMATION_PHRASE.' ».',
        ];
    }
}
