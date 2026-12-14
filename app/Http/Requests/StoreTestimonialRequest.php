<?php

namespace App\Http\Requests;

use App\Rules\Recaptcha;
use App\Services\Security\Recaptcha as RecaptchaVerifier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTestimonialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim(preg_replace('/\s+/u', ' ', (string) $this->input('name'))),
            'comment' => trim((string) $this->input('comment')),
            'contact' => trim((string) $this->input('contact')) ?: null,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'district_id' => ['nullable', 'integer', Rule::exists('districts', 'id')->where('is_active', true)],
            'service_id' => ['nullable', 'integer', Rule::exists('services', 'id')->where('is_active', true)],
            'rating' => ['required', 'integer', 'between:1,5'],
            // Bağlantı içeren yorum kabul edilmez: spam'in neredeyse tamamı link taşır.
            'comment' => ['required', 'string', 'min:20', 'max:1000', 'not_regex:/(https?:\/\/|www\.|\.(com|net|org|xyz|ru)\b)/i'],
            'contact' => ['nullable', 'string', 'max:150'],
            'consent' => ['accepted'],
            'website' => ['nullable', 'max:0'], // honeypot: gerçek kullanıcılar boş bırakır
            RecaptchaVerifier::FIELD => app(RecaptchaVerifier::class)->enabled()
                ? ['required', new Recaptcha]
                : ['nullable'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'ad', 'rating' => 'puan', 'comment' => 'yorum', 'contact' => 'iletişim bilgisi'];
    }

    public function messages(): array
    {
        return [
            'comment.min' => 'Yorumunuz en az 20 karakter olmalı.',
            'comment.not_regex' => 'Yorumda internet adresi paylaşılamaz.',
            'rating.required' => 'Lütfen bir puan seçin.',
            'consent.accepted' => 'Yorumunuzun adınızla birlikte yayınlanmasını onaylamanız gerekir.',
            'website.max' => 'Form doğrulanamadı.',
            RecaptchaVerifier::FIELD.'.required' => 'Güvenlik doğrulaması tamamlanamadı. Sayfayı yenileyip tekrar deneyin.',
        ];
    }
}
