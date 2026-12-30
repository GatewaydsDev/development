<?php

namespace App\Http\Controllers\ContactDirectory;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContactDirectory\PreviewEmailTemplateRequest;
use App\Http\Requests\ContactDirectory\StoreEmailTemplateRequest;
use App\Http\Requests\ContactDirectory\UpdateEmailTemplateRequest;
use App\Models\ContactDirectory\EmailTemplate;
use App\Services\ContactDirectory\EmailTemplateAiBuilder;
use App\Services\ContactDirectory\EmailTemplateRenderer;
use App\Support\BidApplicationText;
use App\Support\EditorImage;
use App\Support\IntroductionEmailLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EmailTemplateController extends Controller
{
    public function index(Request $request, EmailTemplateRenderer $renderer): Response
    {
        $filters = $request->only(['search', 'category', 'is_active', 'visibility']);

        $templates = EmailTemplate::query()
            ->visibleTo($request->user())
            ->with(['owner:id,name'])
            ->when((string) ($filters['search'] ?? '') !== '', function ($query) use ($filters): void {
                $search = (string) $filters['search'];
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('subject', 'like', "%{$search}%");
                });
            })
            ->when(! empty($filters['category']), fn ($query): mixed => $query->where('category', (string) $filters['category']))
            ->when(! empty($filters['visibility']), fn ($query): mixed => $query->where('visibility', (string) $filters['visibility']))
            ->when(array_key_exists('is_active', $filters), fn ($query): mixed => $query->where('is_active', (bool) $filters['is_active']))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(function (EmailTemplate $template) use ($renderer): EmailTemplate {
                $template->body = $renderer->toHtml($template->body);

                return $template;
            });

        $visible = EmailTemplate::query()->visibleTo($request->user());

        return Inertia::render('ContactDirectory/EmailTemplates/Index', [
            'filters' => $filters,
            'templates' => $templates,
            'statistics' => [
                'total' => (clone $visible)->count(),
                'active' => (clone $visible)->where('is_active', true)->count(),
                'inactive' => (clone $visible)->where('is_active', false)->count(),
                'organization' => (clone $visible)->where('visibility', 'organization')->count(),
                'private' => (clone $visible)->where('visibility', 'private')->count(),
                'supplier_request' => (clone $visible)->where('visibility', 'supplier_request')->count(),
                'contact_email' => (clone $visible)->where('visibility', 'contact_email')->count(),
            ],
            'categories' => EmailTemplate::categoryChoices(),
            'placeholders' => EmailTemplate::placeholders(),
            'fieldTables' => $request->user()?->bypassesPermissionChecks() ? EmailTemplate::fieldTables() : [],
            'visibilityOptions' => collect(EmailTemplate::VISIBILITY_LABELS)
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
            'companyBrand' => $renderer->brandPayload(),
        ]);
    }

    public function aiBuild(Request $request, EmailTemplateAiBuilder $builder): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('manage-email-templates'), 403);

        $validated = $request->validate([
            'prompt' => ['required', 'string', 'max:2000'],
            'mode' => ['required', 'in:full,section'],
            'chip' => ['nullable', 'string', 'max:40'],
        ]);

        return response()->json($builder->build(
            $request->user(),
            $validated['prompt'],
            $validated['mode'],
            (string) ($validated['chip'] ?? ''),
        ));
    }

    public function uploadImage(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('manage-email-templates'), 403);

        $validated = $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
        ]);

        $path = EditorImage::store($validated['image']);

        return response()->json([
            'url' => '/storage/'.$path,
        ]);
    }

    public function store(StoreEmailTemplateRequest $request): mixed
    {
        $validated = $request->validated();

        $template = EmailTemplate::create([
            ...$validated,
            'owner_id' => $request->user()->id,
        ]);

        return redirect()->route('contact-directory.email-templates.index')->with('success', 'Template created.');
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        $extension = strtolower((string) $file?->getClientOriginalExtension());

        if ($file === null || ! BidApplicationText::allowsImportExtension($extension)) {
            throw ValidationException::withMessages([
                'file' => 'Load a text file or a PDF.',
            ]);
        }

        return back()->with([
            'success' => 'Email text loaded.',
            'imported_email_template' => BidApplicationText::fromUploadedFile($file),
            'imported_email_template_name' => BidApplicationText::nameFromFilename($file->getClientOriginalName()),
        ]);
    }

    public function update(UpdateEmailTemplateRequest $request, EmailTemplate $emailTemplate): mixed
    {
        $validated = $request->validated();

        abort_unless($this->canEdit($request->user(), $emailTemplate), 403);

        $emailTemplate->update($validated);

        return back()->with('success', 'Template updated.');
    }

    public function destroy(Request $request, EmailTemplate $emailTemplate): mixed
    {
        abort_unless($this->canEdit($request->user(), $emailTemplate), 403);

        $emailTemplate->delete();

        return back()->with('success', 'Template deleted.');
    }

    private function canEdit(mixed $user, EmailTemplate $template): bool
    {
        return $template->owner_id === $user->id || $template->visibility !== 'private';
    }

    public function preview(PreviewEmailTemplateRequest $request, EmailTemplate $emailTemplate, EmailTemplateRenderer $renderer): mixed
    {
        $validated = $request->validated();

        $rendered = $renderer->render($emailTemplate, $validated['values'] ?? []);
        $rendered['body'] = IntroductionEmailLayout::withoutIntroductionSentPlaceholder((string) ($rendered['body'] ?? ''));
        $rendered['subject'] = IntroductionEmailLayout::withoutIntroductionSentPlaceholder((string) ($rendered['subject'] ?? ''));

        return back()->with([
            'rendered' => $rendered,
        ]);
    }
}
