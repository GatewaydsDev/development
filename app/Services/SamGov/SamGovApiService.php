<?php

namespace App\Services\SamGov;

use App\Exceptions\SamGovException;
use App\Exceptions\SamGovQuotaException;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;
use Throwable;

class SamGovApiService
{
    public function __construct(private SamGovQuota $quota) {}

    /**
     * Search the SAM.gov Opportunities API v2.
     *
     * The API key is added on the server. Dates may be YYYY-MM-DD or MM/DD/YYYY
     * and are sent to SAM.gov as MM/DD/YYYY. postedFrom and postedTo are required,
     * and the range cannot be longer than one year.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws ValidationException
     * @throws SamGovException
     */
    public function searchOpportunities(array $filters): array
    {
        $validated = $this->validatedFilters($filters);
        $url = trim((string) config('services.sam_gov.url'));
        $apiKey = trim((string) config('services.sam_gov.api_key'));

        if ($url === '') {
            throw new SamGovException('Set SAM_GOV_API_URL before searching SAM.gov.', 500);
        }

        if ($apiKey === '') {
            throw new SamGovException('Set SAM_GOV_API_KEY before searching SAM.gov.', 500);
        }

        return $this->send($url, $this->query($validated, $apiKey));
    }

    /**
     * Load the published description, which holds the scope of work.
     * The API key is added here and is not returned with the text.
     *
     * @throws SamGovException
     */
    public function noticeDescription(string $noticeId): string
    {
        $noticeId = trim($noticeId);

        if ($noticeId === '' || preg_match('/^[A-Za-z0-9-]+$/', $noticeId) !== 1) {
            throw new SamGovException('This opportunity does not have a usable SAM.gov notice id.', 422);
        }

        $url = trim((string) config('services.sam_gov.description_url'));
        $apiKey = trim((string) config('services.sam_gov.api_key'));

        if ($url === '') {
            throw new SamGovException('Set SAM_GOV_DESCRIPTION_URL before reading a SAM.gov description.', 500);
        }

        if ($apiKey === '') {
            throw new SamGovException('Set SAM_GOV_API_KEY before searching SAM.gov.', 500);
        }

        $payload = $this->send($url, [
            'noticeid' => $noticeId,
            'api_key' => $apiKey,
        ]);
        $description = $payload['description'] ?? '';

        if (! is_string($description)) {
            return '';
        }

        return $this->redactSecrets($this->cleanDescription($description));
    }

    /**
     * @param  array<string, int|string>  $query
     * @return array<string, mixed>
     *
     * @throws SamGovException
     */
    private function send(string $url, array $query): array
    {
        $quota = $this->quota->status();

        if ($quota['exhausted']) {
            Log::warning('SAM.gov daily quota is exhausted. The request was not sent.', [
                'status' => 429,
            ]);

            throw new SamGovQuotaException(
                (string) $quota['message'],
                (string) $quota['recorded_at'],
            );
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout(min(10, $this->timeout()))
                ->timeout($this->timeout())
                ->retry(
                    $this->retryTimes(),
                    fn (int $attempt): int => $this->retrySleep() * (2 ** max(0, $attempt - 1)),
                    fn (Throwable $exception): bool => $this->shouldRetry($exception),
                    throw: false,
                )
                ->get($url, $query);
        } catch (ConnectionException $exception) {
            throw new SamGovException('SAM.gov could not be reached.', 503);
        } catch (Throwable $exception) {
            throw new SamGovException(SamGovException::redact($exception->getMessage()), 503);
        }

        return $this->payload($response);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validatedFilters(array $filters): array
    {
        $filters = collect($filters)
            ->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)
            ->all();

        $validator = Validator::make($filters, [
            'postedFrom' => ['required', 'string', $this->dateRule('posted from')],
            'postedTo' => ['required', 'string', $this->dateRule('posted to')],
            'title' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'size:2', 'alpha'],
            'ptype' => ['nullable', 'string', 'max:10'],
            'solnum' => ['nullable', 'string', 'max:100'],
            'noticeid' => ['nullable', 'string', 'max:100'],
            'ncode' => ['nullable', 'string', 'max:20'],
            'rdlfrom' => ['nullable', 'string', $this->dateRule('response deadline from')],
            'rdlto' => ['nullable', 'string', $this->dateRule('response deadline to')],
            'limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'offset' => ['nullable', 'integer', 'min:0'],
        ]);

        $validator->after(function ($validator) use ($filters): void {
            $this->validateDateRange($validator, $filters, 'postedFrom', 'postedTo', 'posted');
            $this->validateDateRange($validator, $filters, 'rdlfrom', 'rdlto', 'response deadline');
        });

        $validated = $validator->validate();
        $validated['limit'] = (int) ($validated['limit'] ?? 10);
        $validated['offset'] = (int) ($validated['offset'] ?? 0);

        return $validated;
    }

    private function dateRule(string $label): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($label): void {
            if (! is_string($value) || $this->parseDate($value) === null) {
                $fail("The {$label} date must use YYYY-MM-DD or MM/DD/YYYY.");
            }
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function validateDateRange(ValidatorInstance $validator, array $filters, string $fromKey, string $toKey, string $label): void
    {
        $from = $this->parseDate((string) ($filters[$fromKey] ?? ''));
        $to = $this->parseDate((string) ($filters[$toKey] ?? ''));

        if ($from === null || $to === null) {
            return;
        }

        if ($to->lt($from)) {
            $validator->errors()->add($toKey, "The {$label} end date must be on or after the start date.");
        }

        if ($from->copy()->addYear()->lt($to)) {
            $validator->errors()->add($toKey, "The {$label} date range cannot be longer than one year.");
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, int|string>
     */
    private function query(array $filters, string $apiKey): array
    {
        $query = [
            'postedFrom' => $this->apiDate((string) $filters['postedFrom']),
            'postedTo' => $this->apiDate((string) $filters['postedTo']),
            'limit' => min(1000, max(1, (int) $filters['limit'])),
            'offset' => max(0, (int) $filters['offset']),
        ];

        foreach (['title', 'ptype', 'solnum', 'noticeid', 'ncode', 'rdlfrom', 'rdlto'] as $key) {
            $value = $filters[$key] ?? null;

            if (! is_string($value) || $value === '') {
                continue;
            }

            $query[$key] = in_array($key, ['rdlfrom', 'rdlto'], true)
                ? $this->apiDate($value)
                : $value;
        }

        if (is_string($filters['state'] ?? null) && $filters['state'] !== '') {
            $query['state'] = strtoupper($filters['state']);
        }

        unset($query['status'], $query['typeOfSetAside']);

        $query['api_key'] = $apiKey;

        return $query;
    }

    private function payload(Response $response): array
    {
        if ($response->failed()) {
            Log::warning('SAM.gov request failed.', [
                'status' => $response->status(),
            ]);

            if ($this->isDailyQuota($response)) {
                $this->quota->remember();
                $stored = $this->quota->status();

                throw new SamGovQuotaException(
                    SamGovQuota::MESSAGE,
                    (string) ($stored['recorded_at'] ?? now()->toIso8601String()),
                );
            }

            throw new SamGovException($this->errorMessage($response), $response->status());
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new SamGovException('SAM.gov returned an unexpected response.', $response->status());
        }

        return $payload;
    }

    private function errorMessage(Response $response): string
    {
        $message = match ($response->status()) {
            400 => 'SAM.gov rejected the search. Check the dates and filters.',
            401 => 'SAM.gov rejected the API key.',
            403 => 'SAM.gov refused access to the opportunities search.',
            404 => 'SAM.gov could not find the opportunities search.',
            429 => 'SAM.gov rate limit was reached. Try again later.',
            500 => 'SAM.gov returned a server error.',
            default => 'SAM.gov returned an unexpected response.',
        };

        $detail = $response->json('errorMessage')
            ?? $response->json('detail')
            ?? $response->json('message');

        if (! is_string($detail) || trim($detail) === '') {
            return $message;
        }

        return $message.' '.SamGovException::redact(trim($detail));
    }

    private function shouldRetry(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        if (! $exception instanceof RequestException) {
            return false;
        }

        $response = $exception->response;

        if ($response instanceof Response && $this->isDailyQuota($response)) {
            return false;
        }

        return in_array($response?->status(), [429, 500, 502, 503, 504], true);
    }

    private function isDailyQuota(Response $response): bool
    {
        if ($response->status() !== 429) {
            return false;
        }

        $body = strtolower($response->body());

        return str_contains($body, 'throttl')
            || str_contains($body, 'daily')
            || str_contains($body, 'quota');
    }

    private function apiDate(string $value): string
    {
        return $this->parseDate($value)?->format('m/d/Y') ?? $value;
    }

    private function parseDate(string $value): ?Carbon
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        foreach (['Y-m-d', 'm/d/Y', 'n/j/Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);
            } catch (Throwable) {
                continue;
            }

            if (! $date instanceof Carbon || $date->format($format) !== $value) {
                continue;
            }

            return $date->startOfDay();
        }

        return null;
    }

    private function redactSecrets(string $value): string
    {
        $value = preg_replace('/api_key=[^&\s"\']+/i', 'api_key=[redacted]', $value) ?? $value;

        return preg_replace('/SAM-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '[redacted]', $value) ?? $value;
    }

    private function cleanDescription(string $html): string
    {
        $html = trim($html);

        if ($html === '') {
            return '';
        }

        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><div>'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $allowed = ['div', 'p', 'br', 'ul', 'ol', 'li', 'strong', 'em', 'b', 'i', 'h1', 'h2', 'h3', 'h4', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'a', 'span'];
        $wrapper = $document->getElementsByTagName('div')->item(0);

        if (! $wrapper instanceof \DOMElement) {
            return trim(strip_tags($html));
        }

        $this->sanitizeNode($wrapper, $allowed);
        $result = '';

        foreach ($wrapper->childNodes as $child) {
            $result .= $document->saveHTML($child);
        }

        return trim($result);
    }

    /**
     * @param  list<string>  $allowed
     */
    private function sanitizeNode(\DOMNode $node, array $allowed): void
    {
        if (! $node->hasChildNodes()) {
            return;
        }

        for ($index = $node->childNodes->length - 1; $index >= 0; $index--) {
            $child = $node->childNodes->item($index);

            if (! $child instanceof \DOMElement) {
                continue;
            }

            $name = strtolower($child->nodeName);

            if (in_array($name, ['script', 'style', 'iframe', 'object', 'embed', 'form'], true)) {
                $node->removeChild($child);

                continue;
            }

            $this->sanitizeNode($child, $allowed);

            if (! in_array($name, $allowed, true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }

            if (! $child->hasAttributes()) {
                continue;
            }

            $remove = [];

            foreach ($child->attributes as $attribute) {
                $attributeName = strtolower($attribute->nodeName);

                if ($name === 'a' && $attributeName === 'href' && preg_match('/^(https?:|mailto:)/i', trim((string) $attribute->nodeValue)) === 1) {
                    continue;
                }

                $remove[] = $attribute->nodeName;
            }

            foreach ($remove as $attributeName) {
                $child->removeAttribute($attributeName);
            }
        }
    }

    private function timeout(): int
    {
        return max(1, (int) config('services.sam_gov.timeout', 30));
    }

    private function retryTimes(): int
    {
        return max(1, (int) config('services.sam_gov.retry_times', 3));
    }

    private function retrySleep(): int
    {
        return max(0, (int) config('services.sam_gov.retry_sleep_ms', 500));
    }
}
