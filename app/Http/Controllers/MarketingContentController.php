<?php

namespace App\Http\Controllers;

use App\Models\ContentCategory;
use App\Models\ContentPlan;
use App\Services\MarketingWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MarketingContentController extends Controller
{
    public function __construct(private MarketingWorkspace $workspace) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:160', 'status' => ['nullable', Rule::in(array_keys(config('mars_marketing.content_statuses')))],
            'category' => 'nullable|integer|exists:content_categories,id', 'view' => 'nullable|in:board,list',
        ]);

        $scoped = $this->workspace->scoped(ContentPlan::query(), $request->user());
        $counts = (clone $scoped)->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');
        $plans = $scoped->with(['category', 'assignee'])
            ->when(filled($filters['q'] ?? null), fn ($query) => $query->where(function ($search) use ($filters) {
                $search->whereLike('title', '%'.$filters['q'].'%')->orWhereLike('caption', '%'.$filters['q'].'%');
            }))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('content_category_id', $category))
            ->orderByDesc('scheduled_at')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('marketing.content.index', [
            'plans' => $plans, 'counts' => $counts, 'filters' => $filters,
            'categories' => ContentCategory::query()->orderBy('name')->pluck('name', 'id'),
            'statuses' => config('mars_marketing.content_statuses'),
        ]);
    }

    public function create(Request $request)
    {
        return $this->form($request, new ContentPlan(['status' => 'idea']));
    }

    public function show(Request $request, int $content)
    {
        $plan = $this->find($request, $content)->load(['category', 'assignee']);
        $history = DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
            ->where('subject_type', ContentPlan::class)->where('subject_id', (string) $plan->id)
            ->orderByDesc('audit_logs.id')->select('audit_logs.*', 'users.name as actor_name')->paginate(15);

        return view('marketing.content.show', ['plan' => $plan, 'history' => $history]);
    }

    public function edit(Request $request, int $content)
    {
        return $this->form($request, $this->find($request, $content));
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $content)
    {
        $this->find($request, $content);

        return $this->save($request, $content);
    }

    public function duplicate(Request $request, int $content)
    {
        $original = $this->find($request, $content);
        $copy = DB::transaction(function () use ($request, $original) {
            $copy = $original->replicate(['media_path', 'media_name', 'scheduled_at', 'published_at']);
            $copy->title = mb_substr($original->title, 0, 150).' (Salinan)';
            $copy->status = 'draft';
            $copy->assigned_user_id = $request->user()->id;
            $copy->save();
            $this->workspace->log($copy, $request->user(), 'content.duplicated', ['source_id' => $original->id]);

            return $copy;
        });

        return to_route('marketing.content.edit', $copy)->with('status', 'Salinan draft dibuat. Unggah ulang lampiran jika diperlukan.');
    }

    public function destroy(Request $request, int $content)
    {
        $path = DB::transaction(function () use ($request, $content) {
            $plan = $this->find($request, $content, true);
            $this->workspace->log($plan, $request->user(), 'content.deleted', ['title' => $plan->title]);
            $plan->delete();

            return $plan->media_path;
        });

        $this->removeUpload($path);

        return to_route('marketing.content.index')->with('status', 'Konten dihapus.');
    }

    public function attachment(Request $request, int $content)
    {
        $plan = $this->find($request, $content);
        abort_unless($plan->media_path && str_starts_with($plan->media_path, 'marketing-content/')
            && Storage::disk('local')->exists($plan->media_path), 404);

        return Storage::disk('local')->download($plan->media_path, $plan->media_name ?: 'lampiran');
    }

    private function save(Request $request, ?int $content = null)
    {
        $categoryExists = Rule::exists('content_categories', 'id')->where('is_active', true);
        if ($content !== null) {
            $editingPlan = $this->find($request, $content);
            if ((string) $request->input('content_category_id') === (string) $editingPlan->content_category_id) {
                $categoryExists = Rule::exists('content_categories', 'id');
            }
        }
        $data = $request->validate([
            'title' => 'required|string|max:160', 'content_category_id' => ['required', 'integer', $categoryExists],
            'caption' => 'nullable|string|max:16000', 'target_audience' => 'nullable|string|max:160',
            'distribution_channel' => ['required', Rule::in(array_keys(config('mars_marketing.channels')))],
            'scheduled_at' => 'required_if:status,scheduled|nullable|date_format:Y-m-d\TH:i',
            'assigned_user_id' => $this->workspace->assignedRule($request->user()),
            'call_to_action' => 'nullable|string|max:255', 'support_url' => 'nullable|url:http,https|max:512',
            'notes' => 'nullable|string|max:8000',
            'status' => ['required', Rule::in(array_keys(config('mars_marketing.content_statuses')))],
            'confirm_publish' => 'sometimes|accepted',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,webp,mp4,webm,pdf,docx|max:20480',
            'remove_attachment' => 'nullable|boolean',
        ]);

        $data['assigned_user_id'] = $data['assigned_user_id'] ?? $request->user()->id;
        $data['scheduled_at'] = $this->workspace->localToStored($data['scheduled_at'] ?? null);
        $file = $request->file('attachment');
        $newPath = $file?->store('marketing-content', 'local');
        if ($file && ! $newPath) {
            throw ValidationException::withMessages(['attachment' => 'Lampiran gagal disimpan.']);
        }

        try {
            [$plan, $replaced] = DB::transaction(function () use ($request, $content, $data, $file, $newPath) {
                $plan = $content === null ? new ContentPlan : $this->find($request, $content, true);
                $oldStatus = $plan->status;
                if ($data['status'] === 'published' && $oldStatus !== 'published' && ! $request->boolean('confirm_publish')) {
                    throw ValidationException::withMessages(['confirm_publish' => 'Konfirmasikan bahwa konten sudah dipublikasikan.']);
                }
                $remove = $newPath || $request->boolean('remove_attachment');
                $replaced = $remove ? $plan->media_path : null;
                $plan->fill(Arr::except($data, ['attachment', 'confirm_publish', 'remove_attachment']));
                if ($data['status'] === 'published') {
                    $plan->published_at ??= now();
                }
                if ($remove) {
                    $plan->media_path = $newPath;
                    $plan->media_name = $file ? mb_substr(preg_replace('/[\x00-\x1F\x7F]/', '', $file->getClientOriginalName()), 0, 255) : null;
                }

                $changed = array_keys($plan->getDirty());
                $plan->save();
                $this->workspace->log($plan, $request->user(), $content ? 'content.updated' : 'content.created', [
                    'from' => $oldStatus, 'to' => $plan->status, 'fields' => $changed,
                ]);

                return [$plan, $replaced];
            });
        } catch (\Throwable $error) {
            $this->removeUpload($newPath);
            throw $error;
        }

        $this->removeUpload($replaced);

        return to_route('marketing.content.show', $plan)->with('status', 'Konten tersimpan.');
    }

    private function removeUpload(?string $path): void
    {
        if ($path && str_starts_with($path, 'marketing-content/')) {
            Storage::disk('local')->delete($path);
        }
    }

    private function find(Request $request, int $id, bool $lock = false): ContentPlan
    {
        return $this->workspace->scoped(ContentPlan::query(), $request->user())
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function form(Request $request, ContentPlan $plan)
    {
        return view('marketing.content.form', [
            'plan' => $plan,
            'categories' => ContentCategory::query()->where('is_active', true)
                ->when($plan->content_category_id, fn ($query) => $query->orWhereKey($plan->content_category_id))
                ->orderBy('name')->pluck('name', 'id'),
            'users' => $this->workspace->team($request->user())
                ? $this->workspace->assignees()->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }
}
