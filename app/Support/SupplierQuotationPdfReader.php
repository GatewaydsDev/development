<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Smalot\PdfParser\Parser;
use Throwable;

class SupplierQuotationPdfReader
{
    /**
     * @param  list<array{id: int, name: string}>  $products
     * @param  list<array{id: int, label: string}>  $suppliers
     * @return array<string, mixed>
     */
    public static function read(UploadedFile $file, array $products = [], array $suppliers = []): array
    {
        return self::fromText(self::text($file), $products, $suppliers);
    }

    /**
     * @param  list<array{id: int, name: string}>  $products
     * @param  list<array{id: int, label: string}>  $suppliers
     * @return array<string, mixed>
     */
    public static function fromText(string $text, array $products = [], array $suppliers = []): array
    {
        $plain = trim(preg_replace("/[ \t]+/", ' ', str_replace(["\r\n", "\r"], "\n", $text)) ?? '');
        $supplier = self::supplier($plain, $suppliers);
        $revision = self::match($plain, '/(?:^|\n)\s*(?:rev(?:ision)?)\s*[:#-]?\s*([A-Za-z0-9][A-Za-z0-9.\-]{0,20})/i');

        return [
            'readable' => $plain !== '',
            'contact_id' => $supplier['contact_id'],
            'supplier_name' => $supplier['supplier_name'],
            'quote_number' => self::match($plain, '/(?:quote|quotation|proposal)\s*(?:no\.?|number|#)?\s*[:#-]?\s*([A-Za-z0-9][A-Za-z0-9\/\-]{1,40})/i'),
            'quote_date' => self::dateAfter($plain, '/(?:quote\s*date|quoted\s*on|date\s*of\s*quote|issued(?:\s*on)?|date)\s*[:\-]?\s*/i'),
            'expires_at' => self::dateAfter($plain, '/(?:expires|expiration|valid\s*(?:until|through|thru)|good\s*(?:until|through))\s*[:\-]?\s*/i'),
            'revisions' => $revision ? [['label' => $revision]] : [],
            'included_scope' => self::html(self::section($plain, '/(?:included\s*scope|scope\s*of\s*(?:work|supply)|inclusions|scope)\b/i', ['exclusions', 'excluded', 'pricing notes', 'notes', 'terms'])),
            'exclusions' => self::html(self::section($plain, '/(?:exclusions|excluded)\b/i', ['pricing notes', 'notes', 'terms', 'included scope', 'scope'])),
            'pricing_notes' => self::html(self::section($plain, '/(?:pricing\s*notes|commercial\s*notes|notes|comments)\b/i', ['exclusions', 'excluded', 'included scope', 'scope', 'terms'])),
            'products' => self::products($plain, $products),
        ];
    }

    private static function text(UploadedFile $file): string
    {
        $path = $file->getRealPath();

        if ($path === false) {
            return '';
        }

        try {
            return mb_substr((new Parser)->parseFile($path)->getText(), 0, 50000);
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * @param  list<array{id: int, label: string}>  $suppliers
     * @return array{contact_id: ?int, supplier_name: ?string}
     */
    private static function supplier(string $text, array $suppliers): array
    {
        $named = self::match($text, '/(?:supplier|vendor|prepared\s*by|from)\s*[:\-]\s*([^\n]{2,120})/i');
        $contactId = null;
        $label = null;

        foreach ($suppliers as $supplier) {
            $name = trim($supplier['label']);

            if (mb_strlen($name) < 3 || ! self::contains($text, $name)) {
                continue;
            }

            if ($label === null || mb_strlen($name) > mb_strlen($label)) {
                $contactId = $supplier['id'];
                $label = $name;
            }
        }

        return [
            'contact_id' => $contactId,
            'supplier_name' => $label ?: ($named ? trim($named, " \t.:;-") : null),
        ];
    }

    /**
     * @param  list<array{id: int, name: string}>  $products
     * @return list<array{product_id: int, product_name: string, unit_price: ?string}>
     */
    private static function products(string $text, array $products): array
    {
        $found = [];
        $catalog = $products;
        usort($catalog, fn (array $left, array $right): int => mb_strlen($right['name']) <=> mb_strlen($left['name']));

        foreach ($catalog as $product) {
            $name = trim($product['name']);

            if (mb_strlen($name) < 4) {
                continue;
            }

            $position = mb_stripos($text, $name);

            if ($position === false) {
                continue;
            }

            $window = mb_substr($text, $position, mb_strlen($name) + 80);
            $price = null;

            if (preg_match('/\$?\s*([0-9]{1,3}(?:,[0-9]{3})*(?:\.[0-9]{2})|[0-9]+\.[0-9]{2})/', $window, $match) === 1) {
                $price = str_replace(',', '', $match[1]);
            }

            $found[$product['id']] = [
                'product_id' => $product['id'],
                'product_name' => $name,
                'unit_price' => $price,
            ];
        }

        return array_values($found);
    }

    /**
     * @param  list<string>  $stops
     */
    private static function section(string $text, string $start, array $stops): ?string
    {
        if (preg_match($start, $text, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $from = $match[0][1] + strlen($match[0][0]);
        $rest = trim(substr($text, $from));
        $rest = ltrim($rest, " :-\n");
        $cut = strlen($rest);

        foreach ($stops as $stop) {
            $position = stripos($rest, $stop);

            if ($position !== false && $position > 0 && $position < $cut) {
                $cut = $position;
            }
        }

        $section = trim(substr($rest, 0, $cut));

        return $section === '' ? null : $section;
    }

    private static function dateAfter(string $text, string $label): ?string
    {
        if (preg_match($label, $text, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $window = substr($text, $match[0][1] + strlen($match[0][0]), 40);

        if (preg_match('/(\d{4}-\d{2}-\d{2}|\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}|[A-Za-z]{3,9}\.?\s+\d{1,2},?\s+\d{4})/', $window, $found) !== 1) {
            return null;
        }

        try {
            return Carbon::parse($found[1])->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private static function match(string $text, string $pattern): ?string
    {
        if (preg_match($pattern, $text, $match) !== 1) {
            return null;
        }

        $value = trim($match[1]);

        return $value === '' ? null : $value;
    }

    private static function contains(string $text, string $needle): bool
    {
        return mb_stripos($text, $needle) !== false;
    }

    private static function html(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $blocks = preg_split("/\n{2,}/", trim($text)) ?: [];

        return collect($blocks)
            ->map(fn (string $block): string => '<p>'.e(trim($block)).'</p>')
            ->implode('');
    }
}
