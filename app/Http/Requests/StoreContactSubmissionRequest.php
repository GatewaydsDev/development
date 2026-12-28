<?php

namespace App\Http\Requests;

use App\Support\ContactRequestGuard;
use App\Support\ContactRobotCheck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreContactSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $source = $this->plain($this->input('source_url'));
        $host = strtolower((string) parse_url($source, PHP_URL_HOST));
        $allowed = array_filter([
            strtolower($this->getHost()),
            strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
        ]);

        if ($host === '' || ! in_array($host, $allowed, true) || strlen($source) > 255) {
            $source = '';
        }

        $state = $this->plain($this->input('state'));
        $country = $this->plain($this->input('country'));

        $payload = [
            'name' => $this->plain($this->input('name')),
            'email' => strtolower($this->plain($this->input('email'))),
            'phone_number' => $this->plain($this->input('phone_number')),
            'organization' => $this->plain($this->input('organization')),
            'address' => $this->plain($this->input('address')),
            'state' => $state === '' ? null : strtoupper($state),
            'country' => $country === '' ? null : strtoupper($country),
            'project_type' => $this->plain($this->input('project_type')),
            'message' => $this->plain($this->input('message'), true),
            'source_url' => $source,
            'website' => $this->plain($this->input('website')),
        ];

        if ($this->exists('inquiry_type')) {
            $payload['inquiry_type'] = $this->plain($this->input('inquiry_type'));
        }

        $this->merge($payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone_number' => ['nullable', 'string', 'max:50'],
            'organization' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'in:NJ,NY,PA'],
            'country' => ['nullable', 'string', 'in:US'],
            'project_type' => ['nullable', 'string', 'max:255'],
            'inquiry_type' => [
                Rule::requiredIf(function (): bool {
                    if ($this->exists('inquiry_type')) {
                        return true;
                    }

                    $path = parse_url((string) $this->input('source_url'), PHP_URL_PATH);

                    return in_array($path, ['/contact', '/register-request'], true);
                }),
                'nullable',
                'string',
                'in:General Inquiry,Registration / Portal Access,Request a Quote,Project Review',
            ],
            'message' => ['required', 'string', 'max:5000', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && preg_match_all('/https?:\/\//i', $value) > 3) {
                    $fail('Please shorten the links in your message.');
                }
            }],
            'source_url' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'contact_guard' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! ContactRequestGuard::accepted($value)) {
                    $fail('Please refresh the page and try again.');
                }
            }],
            'challenge_token' => ['nullable', 'string'],
            'challenge_answer' => ['nullable', 'string'],
            'cf-turnstile-response' => ['nullable', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! ContactRobotCheck::passes($this)) {
                $validator->errors()->add('captcha', ContactRobotCheck::failureMessage());
            }
        });
    }

    private function plain(mixed $value, bool $keepNewlines = false): string
    {
        $text = strip_tags((string) $value);
        $text = str_replace(["\0", "\r"], '', $text);

        if (! $keepNewlines) {
            $text = str_replace("\n", ' ', $text);
        }

        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? $text;
        $text = preg_replace("/[ \t]{2,}/", ' ', $text) ?? $text;

        return trim($text);
    }
}
