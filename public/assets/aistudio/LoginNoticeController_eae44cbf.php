<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LoginNoticeController extends Controller
{
    private const NOTICE_TYPE = 'login_notice';
    private const NOTICE_CHANNEL = 'in_app';
    private const CHUNK_SIZE = 500;

    /**
     * Display login notices.
     */
    public function index(): View
    {
        $notices = $this->baseNoticeQuery()
            ->latest('created_at')
            ->paginate(20);

        return view('admin.login-notice.index', compact('notices'));
    }

    /**
     * Show create form.
     */
    public function create(): View
    {
        $users = User::query()
            ->select('id', 'name', 'username', 'phone')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return view('admin.login-notice.create', compact('users'));
    }

    /**
     * Store new login notice.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string'],
            'audience' => ['required', Rule::in(['all', 'user'])],
            'user_id' => [
                'nullable',
                'required_if:audience,user',
                'integer',
                'exists:users,id',
            ],
        ]);

        $noticeKey = (string) Str::uuid();
        $targetUserId = $validated['audience'] === 'user' ? (int) $validated['user_id'] : null;

        DB::transaction(function () use ($validated, $noticeKey, $targetUserId): void {
            $usersQuery = User::query()->select('id');

            if ($targetUserId !== null) {
                $usersQuery->where('id', $targetUserId);
            }

            $usersQuery->chunkById(self::CHUNK_SIZE, function ($items) use ($validated, $noticeKey): void {
                $now = now();
                $payload = json_encode([
                    'audience' => $validated['audience'],
                    'notice_key' => $noticeKey,
                    'is_active' => true,
                ], JSON_UNESCAPED_UNICODE);

                $rows = $items->map(static fn ($user): array => [
                    'user_id' => $user->id,
                    'channel' => self::NOTICE_CHANNEL,
                    'title' => $validated['title'],
                    'body' => $validated['body'],
                    'data' => $payload,
                    'type' => self::NOTICE_TYPE,
                    'read_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                if ($rows !== []) {
                    Notification::insert($rows);
                }
            });
        });

        return redirect()
            ->route('admin.login-notice.index')
            ->with('success', 'Login notice published successfully.');
    }

    /**
     * Show edit form.
     */
    public function edit(int $id): View
    {
        $notice = $this->findNotice($id);

        return view('admin.login-notice.edit', compact('notice'));
    }

    /**
     * Update notice and all matching copies.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string'],
        ]);

        $notice = $this->findNotice($id);

        DB::transaction(function () use ($notice, $validated): void {
            $this->noticeGroupQuery($notice)->update([
                'title' => $validated['title'],
                'body' => $validated['body'],
                'updated_at' => now(),
            ]);
        });

        return redirect()
            ->route('admin.login-notice.index')
            ->with('success', 'Login notice updated successfully.');
    }

    /**
     * Toggle read/unread status.
     */
    public function markRead(int $id): RedirectResponse
    {
        $notice = $this->findNotice($id);

        $notice->update([
            'read_at' => $notice->read_at ? null : now(),
        ]);

        return back()->with('success', 'Notice status updated successfully.');
    }

    /**
     * Delete one notice and its copies.
     */
    public function destroy(int $id): RedirectResponse
    {
        $notice = $this->findNotice($id);

        DB::transaction(function () use ($notice): void {
            $this->noticeGroupQuery($notice)->delete();
        });

        return redirect()
            ->route('admin.login-notice.index')
            ->with('success', 'Login notice deleted successfully.');
    }

    /**
     * Bulk delete notices and their copies.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $notices = $this->baseNoticeQuery()
            ->whereIn('id', $validated['ids'])
            ->get();

        if ($notices->isEmpty()) {
            return redirect()
                ->route('admin.login-notice.index')
                ->with('success', 'No matching notices found to delete.');
        }

        $noticeKeys = [];
        $fallbackIds = [];

        foreach ($notices as $notice) {
            $key = $this->extractNoticeKey($notice);
            if ($key !== null) {
                $noticeKeys[$key] = true;
            } else {
                $fallbackIds[] = (int) $notice->id;
            }
        }

        DB::transaction(function () use ($noticeKeys, $fallbackIds): void {
            $query = $this->baseNoticeQuery()->where(function (Builder $q) use ($noticeKeys, $fallbackIds): void {
                $hasCondition = false;

                if ($noticeKeys !== []) {
                    $q->whereIn('data->notice_key', array_keys($noticeKeys));
                    $hasCondition = true;
                }

                if ($fallbackIds !== []) {
                    if ($hasCondition) {
                        $q->orWhereIn('id', $fallbackIds);
                    } else {
                        $q->whereIn('id', $fallbackIds);
                    }
                }
            });

            $query->delete();
        });

        return redirect()
            ->route('admin.login-notice.index')
            ->with('success', 'Selected notices deleted successfully.');
    }

    /**
     * Base query for in-app login notices.
     */
    private function baseNoticeQuery(): Builder
    {
        return Notification::query()
            ->where('type', self::NOTICE_TYPE)
            ->where('channel', self::NOTICE_CHANNEL);
    }

    /**
     * Query all copies belonging to the same notice group.
     */
    private function noticeGroupQuery(Notification $notice): Builder
    {
        $query = $this->baseNoticeQuery();
        $noticeKey = $this->extractNoticeKey($notice);

        if ($noticeKey !== null) {
            return $query->where('data->notice_key', $noticeKey);
        }

        return $query->where('id', $notice->id);
    }

    /**
     * Safely extract notice_key from model data.
     */
    private function extractNoticeKey(Notification $notice): ?string
    {
        $data = $notice->data;

        if (is_string($data) && $data !== '') {
            $decoded = json_decode($data, true);
            $data = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($data)) {
            return null;
        }

        $key = $data['notice_key'] ?? null;

        return is_string($key) && $key !== '' ? $key : null;
    }

    /**
     * Find notice safely.
     */
    private function findNotice(int $id): Notification
    {
        return $this->baseNoticeQuery()
            ->where('id', $id)
            ->firstOrFail();
    }
}
