<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\User;
use App\Support\BidAccess;
use App\Support\ProductAccess;
use App\Support\ProjectAccess;
use App\Support\QuickSearch;
use App\Support\QuotationAccess;
use App\Support\TakeoffAccess;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

class QuickSearchGuide
{
    /**
     * @return array{available: bool, answer: string|null, links: list<array{title: string, detail: string, href: string}>, message: string|null}
     */
    public function answer(User $user, string $query): array
    {
        $query = trim($query);
        $catalog = $this->catalog($user, $query);
        $fallback = $this->fallback($query, $catalog);
        $baseUrl = rtrim((string) config('services.ai.base_url'), '/');
        $model = trim((string) config('services.ai.search_model'));

        if ($baseUrl === '' || $model === '') {
            return [
                'available' => false,
                'answer' => $fallback['answer'],
                'links' => $fallback['links'],
                'message' => 'The project model is not configured.',
            ];
        }

        try {
            $parsed = $this->complete($baseUrl, $model, $query, $catalog);
        } catch (ConnectionException) {
            $parsed = null;
        }

        if ($parsed === null) {
            return [
                'available' => true,
                'answer' => $fallback['answer'],
                'links' => $fallback['links'],
                'message' => null,
            ];
        }

        $links = [];

        foreach ($parsed['links'] as $id) {
            if (! isset($catalog[$id]) || count($links) >= 3) {
                continue;
            }

            $links[] = $this->present($catalog[$id]);
        }

        if ($links === []) {
            $links = $fallback['links'];
        }

        return [
            'available' => true,
            'answer' => $parsed['answer'] !== '' ? $parsed['answer'] : $fallback['answer'],
            'links' => $links,
            'message' => null,
        ];
    }

    /**
     * Workspace pages for a question, without calling the model.
     *
     * @return array{answer: string|null, links: list<array{title: string, detail: string, href: string}>}
     */
    public function offline(User $user, string $query): array
    {
        $fallback = $this->fallback($query, $this->catalog($user, $query));

        return [
            'answer' => $fallback['answer'],
            'links' => $fallback['links'],
        ];
    }

    /**
     * @param  array<string, array{title: string, detail: string, href: string}>  $catalog
     * @return array{answer: string|null, links: list<array{title: string, detail: string, href: string}>}
     */
    private function fallback(string $query, array $catalog): array
    {
        $ranked = array_map($this->present(...), array_slice(array_values($this->rank($query, $catalog)), 0, 3));
        $first = $ranked[0] ?? null;

        return [
            'answer' => $first
                ? $first['title'].'. '.$first['detail']
                : 'Nothing you can open matches that request.',
            'links' => $ranked,
        ];
    }

    /**
     * @param  array<string, array{title: string, detail: string, href: string}>  $catalog
     * @return array{answer: string, links: list<string>}|null
     */
    private function complete(string $baseUrl, string $model, string $query, array $catalog): ?array
    {
        $lines = [];

        foreach ($catalog as $id => $item) {
            $lines[] = $id.' | '.$item['title'].' | '.$item['detail'].' | '.($item['keywords'] ?? '');
        }

        $request = Http::connectTimeout(4)
            ->timeout(max(4, (int) config('services.ai.search_timeout', 12)))
            ->acceptJson();
        $key = trim((string) config('services.ai.key'));

        if ($key !== '') {
            $request = $request->withToken($key);
        }

        $response = $request->post($baseUrl.'/chat/completions', [
            'model' => $model,
            'temperature' => 0.1,
            'stream' => false,
            'max_tokens' => 220,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => implode(' ', [
                        'You are the search guide for Gateway Door Systems.',
                        'Answer only from the catalog. The catalog is already limited to what this person may open.',
                        'A short phrase such as "new user", "add supplier", "log expense", or "safety meeting" is a request to do that task.',
                        'When they say new, add, create, log, or start, choose the create page for that task.',
                        'Do not mention restricted records, and do not invent pages, prices, or names.',
                        'Reply with JSON only: {"answer":"one short sentence that names the action","links":["catalog id"]}.',
                        'Use at most 3 catalog ids. Put the best action first.',
                    ]),
                ],
                [
                    'role' => 'user',
                    'content' => "Question:\n".$query."\n\nCatalog:\n".implode("\n", $lines),
                ],
            ],
        ]);

        if ($response->failed()) {
            return null;
        }

        return $this->parse((string) data_get($response->json(), 'choices.0.message.content'));
    }

    /**
     * @return array{answer: string, links: list<string>}|null
     */
    private function parse(string $content): ?array
    {
        $content = trim($content);
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $content) ?? $content;
        $decoded = json_decode($content, true);

        if (! is_array($decoded)) {
            return null;
        }

        $answer = trim(strip_tags((string) ($decoded['answer'] ?? '')));
        $links = [];

        foreach ((array) ($decoded['links'] ?? []) as $link) {
            $id = is_array($link) ? (string) ($link['id'] ?? '') : (string) $link;
            $id = trim($id);

            if ($id !== '') {
                $links[] = $id;
            }
        }

        return [
            'answer' => mb_substr($answer, 0, 360),
            'links' => $links,
        ];
    }

    /**
     * @return array<string, array{title: string, detail: string, href: string}>
     */
    private function catalog(User $user, string $query): array
    {
        $catalog = [];

        foreach ($this->pages($user) as $id => $page) {
            $catalog[$id] = $page;
        }

        $words = $this->words($query);
        $seen = [];

        foreach (array_slice($words, 0, 3) as $word) {
            if (mb_strlen($word) < 3) {
                continue;
            }

            foreach (QuickSearch::searchAll($user, $word) as $group) {
                foreach ($group['results'] as $index => $row) {
                    $id = 'record-'.$group['id'].'-'.$index.'-'.substr(sha1($row['href']), 0, 8);

                    if (isset($seen[$row['href']])) {
                        continue;
                    }

                    $seen[$row['href']] = true;
                    $catalog[$id] = [
                        'title' => $row['title'],
                        'detail' => $row['detail'],
                        'href' => $row['href'],
                        'keywords' => '',
                    ];
                }
            }
        }

        foreach ($this->expenseMatches($user, $query) as $expense) {
            $catalog['expense-'.$expense->id] = [
                'title' => $expense->expense_number ?: ($expense->vendor_name ?: $expense->payee),
                'detail' => trim(implode(' · ', array_filter([
                    $expense->vendor_name ?: $expense->payee,
                    $expense->description,
                    '$'.number_format((float) $expense->amount, 2),
                    $expense->payment_status,
                ]))),
                'href' => route('admin.expenses.edit', $expense),
                'keywords' => 'expense',
            ];
        }

        return $catalog;
    }

    /**
     * @return array<string, array{title: string, detail: string, href: string}>
     */
    private function pages(User $user): array
    {
        $pages = [];
        $add = function (string $id, string $title, string $detail, string $href, bool $allowed, string $keywords) use (&$pages): void {
            if ($allowed) {
                $pages[$id] = ['title' => $title, 'detail' => $detail, 'href' => $href, 'keywords' => $keywords];
            }
        };

        $add('products.create', 'Create Product', 'Add a product to the catalog', route('admin.products.create'), ProductAccess::canCreate($user), 'new add create product products catalog');
        $add('products.index', 'Products', 'Open the product catalog', route('admin.products.index'), ProductAccess::canView($user), 'product products catalog list');
        $add('quotations.create', 'Create Quote', 'Start a new quotation', route('admin.quotations.create'), QuotationAccess::canCreate($user), 'new add create quote quotes quotation quotations');
        $add('quotations.index', 'Quotes', 'Open quotations', route('admin.quotations.index'), QuotationAccess::canView($user), 'quote quotes quotation quotations list');
        $add('expenses.create', 'Add Expense', 'Record a purchase in the ledger', route('admin.expenses.create'), $user->hasPermission('manage-expenses'), 'new add create log expense expenses purchase ledger');
        $add('expenses.index', 'Expenses', 'Open the expense ledger', route('admin.expenses.index'), $user->hasPermission('manage-expenses'), 'expense expenses ledger list');
        $add('projects.create', 'Create Project', 'Start a new project', route('admin.projects.create'), ProjectAccess::canCreate($user), 'new add create project projects');
        $add('projects.index', 'Projects', 'Open the project list', route('admin.projects.index'), ProjectAccess::canView($user), 'project projects list');
        $add('takeoffs.create', 'Create Takeoff', 'Start a new takeoff', route('admin.takeoffs.create'), TakeoffAccess::canCreate($user), 'new add create takeoff takeoffs');
        $add('takeoffs.index', 'Takeoffs', 'Open takeoffs', route('admin.takeoffs.index'), TakeoffAccess::canView($user), 'takeoff takeoffs list');
        $add('bids.create', 'Create Bid', 'Start a new bid', route('admin.bids.create'), BidAccess::canCreate($user), 'new add create bid bids');
        $add('bids.index', 'Bids', 'Open bids', route('admin.bids.index'), BidAccess::canView($user), 'bid bids list');
        $add('contacts.create', 'Create Contact', 'Add a person to the directory', route('contact-directory.contacts.create'), Gate::forUser($user)->allows('manage-contacts-directory'), 'new add create contact contacts person directory');
        $add('suppliers.create', 'Add Supplier', 'Create a supplier in the directory', route('contact-directory.contacts.create'), Gate::forUser($user)->allows('manage-contacts-directory'), 'new add create supplier suppliers vendor');
        $add('contacts.index', 'Contacts', 'Open contacts and suppliers', route('contact-directory.contacts.index'), Gate::forUser($user)->allows('view-contacts-directory'), 'contact contacts supplier suppliers directory list');
        $add('users.create', 'Add User', 'Create an account in User Management', route('admin.users.create'), $user->can('create-users'), 'new add create user users account management');
        $add('users.index', 'User Management', 'Open users and accounts', route('admin.users.index'), $user->can('view-users'), 'user users account management list');
        $add('osha.create', 'Log Safety Meeting', 'Start a daily OSHA meeting', route('admin.osha-meetings.create'), $user->can('view-osha-sections'), 'new add create log safety meeting meetings osha daily');
        $add('osha.index', 'Daily OSHA Meetings', 'Open safety meetings', route('admin.osha-meetings.index'), $user->can('view-osha-sections'), 'safety meeting meetings osha daily list');

        return $pages;
    }

    /**
     * @return list<Expense>
     */
    private function expenseMatches(User $user, string $query): array
    {
        if (! $user->hasPermission('manage-expenses')) {
            return [];
        }

        if (! preg_match('/\b(over|above|more than|under|below|less than)\s+\$?\s*(\d+(?:\.\d{1,2})?)/i', $query, $matches)) {
            return [];
        }

        if (! str_contains(mb_strtolower($query), 'expense')) {
            return [];
        }

        $operator = preg_match('/under|below|less/i', $matches[1]) === 1 ? '<=' : '>=';

        return Expense::query()
            ->where('amount', $operator, $matches[2])
            ->orderByDesc('amount')
            ->limit(5)
            ->get()
            ->all();
    }

    /**
     * @param  array{title: string, detail: string, href: string, keywords?: string}  $item
     * @return array{title: string, detail: string, href: string}
     */
    private function present(array $item): array
    {
        return [
            'title' => $item['title'],
            'detail' => $item['detail'],
            'href' => $item['href'],
        ];
    }

    /**
     * @param  array<string, array{title: string, detail: string, href: string, keywords?: string}>  $catalog
     * @return array<string, array{title: string, detail: string, href: string, keywords?: string}>
     */
    private function rank(string $query, array $catalog): array
    {
        $words = $this->words($query);
        $creating = preg_match('/\b(new|add|create|log|start|record|make)\b/i', $query) === 1;
        $scored = [];

        foreach ($catalog as $id => $item) {
            $haystack = mb_strtolower($item['title'].' '.$item['detail'].' '.($item['keywords'] ?? ''));
            $score = 0;

            foreach ($words as $word) {
                if (str_contains($haystack, $word)) {
                    $score += str_contains(mb_strtolower($item['title']), $word) ? 3 : 1;
                }
            }

            if (str_contains($haystack, mb_strtolower($query))) {
                $score += 5;
            }

            if ($score > 0 && $creating && str_ends_with($id, '.create')) {
                $score += 6;
            }

            if ($score > 0) {
                $scored[$id] = $score;
            }
        }

        arsort($scored);
        $ranked = [];

        foreach (array_keys($scored) as $id) {
            $ranked[$id] = $catalog[$id];
        }

        return $ranked;
    }

    /**
     * @return list<string>
     */
    private function words(string $query): array
    {
        $stop = [
            'where', 'how', 'what', 'which', 'who', 'show', 'find', 'list', 'the', 'and', 'for', 'you',
            'can', 'open', 'with', 'from', 'this', 'that', 'over', 'under', 'above', 'below', 'than',
            'more', 'less', 'does', 'have', 'into', 'about', 'new', 'add', 'create', 'log', 'start',
            'record', 'make',
        ];
        $words = preg_split('/[^a-z0-9]+/i', mb_strtolower($query)) ?: [];

        return array_values(array_unique(array_filter(
            $words,
            fn (string $word): bool => mb_strlen($word) > 2 && ! in_array($word, $stop, true),
        )));
    }
}
