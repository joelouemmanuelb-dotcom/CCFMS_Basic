<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Services\SystemHistoryWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    private const DUPLICATE_NAME_CHALLENGE = 'departments.duplicate_name_confirmation';

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,active,inactive'],
        ]);

        $departments = Department::query()
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%');
                });
            })
            ->when(($filters['status'] ?? 'all') !== 'all', fn ($query) => $query->where('is_active', ($filters['status'] ?? 'all') === 'active'))
            ->withCount('staff')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('departments.index', [
            'departments' => $departments,
            'activeCount' => Department::where('is_active', true)->count(),
            'inactiveCount' => Department::where('is_active', false)->count(),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedDepartment($request);

        $normalizedName = mb_strtolower(trim($data['name']));
        $duplicateName = Department::query()->pluck('name')->contains(
            fn (string $name): bool => mb_strtolower(trim($name)) === $normalizedName,
        );

        if ($duplicateName) {
            $token = $request->input('duplicate_name_confirmation_token');
            $challenge = $request->session()->get(self::DUPLICATE_NAME_CHALLENGE);
            $confirmed = is_string($token)
                && is_array($challenge)
                && ($challenge['user_id'] ?? null) === $request->user()->getAuthIdentifier()
                && ($challenge['expires_at'] ?? 0) >= now()->timestamp
                && hash_equals((string) ($challenge['name_hash'] ?? ''), hash('sha256', $normalizedName))
                && hash_equals((string) ($challenge['token_hash'] ?? ''), hash('sha256', $token));

            if (! $confirmed) {
                $confirmationToken = bin2hex(random_bytes(32));
                $request->session()->put(self::DUPLICATE_NAME_CHALLENGE, [
                    'user_id' => $request->user()->getAuthIdentifier(),
                    'name_hash' => hash('sha256', $normalizedName),
                    'token_hash' => hash('sha256', $confirmationToken),
                    'expires_at' => now()->addMinutes(5)->timestamp,
                ]);

                return to_route('departments.index')
                    ->withInput($request->except('duplicate_name_confirmation_token'))
                    ->with('confirm_duplicate_department_name', true)
                    ->with('duplicate_department_confirmation_token', $confirmationToken);
            }

            $request->session()->forget(self::DUPLICATE_NAME_CHALLENGE);
        } else {
            $request->session()->forget(self::DUPLICATE_NAME_CHALLENGE);
        }

        DB::transaction(function () use ($request, $data): void {
            $department = Department::create($data + ['is_active' => true]);
            app(SystemHistoryWriter::class)->record(
                'department.created', $request->user(), details: [], department: $department, source: $department,
            );
        });

        return to_route('departments.index')->with('status', 'Department created.');
    }

    public function edit(Department $department): View
    {
        return view('departments.edit', compact('department'));
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        if ($department->is_customer_relations) {
            $nameChanged = mb_strtolower(trim((string) $request->input('name'))) !== mb_strtolower(trim($department->name));
            $codeChanged = mb_strtoupper(trim((string) $request->input('code'))) !== mb_strtoupper($department->code);
            if ($nameChanged || $codeChanged) {
                throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'The Customer Relations department identity is reserved for staff role assignments.']);
            }
        }
        $data = $this->validatedDepartment($request, $department);

        DB::transaction(function () use ($request, $department, $data): void {
            $department = Department::query()->lockForUpdate()->findOrFail($department->id);
            $before = $this->departmentValues($department);
            $department->update($data);
            $department->refresh();
            $after = $this->departmentValues($department);
            if ($before !== $after) {
                app(SystemHistoryWriter::class)->record(
                    'department.updated',
                    $request->user(),
                    details: app(SystemHistoryWriter::class)->departmentChangeDetails($before, $after),
                    department: $department,
                    source: $department,
                    deduplicationKey: 'department:'.$department->id.':updated:'.$department->updated_at?->format('YmdHis.u'),
                );
            }
        });

        return to_route('departments.index')->with('status', 'Department updated.');
    }

    public function activation(Request $request, Department $department): RedirectResponse
    {
        if ($department->is_customer_relations && $department->is_active) {
            throw \Illuminate\Validation\ValidationException::withMessages(['department' => 'The Customer Relations department must remain active while Customer Relations accounts use it.']);
        }
        DB::transaction(function () use ($request, $department): void {
            $department = Department::query()->lockForUpdate()->findOrFail($department->id);
            $previousActive = (bool) $department->is_active;
            $department->is_active = ! $department->is_active;
            $department->save();
            $department->refresh();
            $eventType = $department->is_active ? 'department.activated' : 'department.deactivated';
            app(SystemHistoryWriter::class)->record(
                $eventType,
                $request->user(),
                details: ['previous_active' => $previousActive, 'new_active' => (bool) $department->is_active],
                department: $department,
                source: $department,
                deduplicationKey: 'department:'.$department->id.':'.$eventType.':'.$department->updated_at?->format('YmdHis.u'),
            );
        });

        return to_route('departments.index')->with('status', 'Department status updated. Existing staff assignments were preserved.');
    }

    private function validatedDepartment(Request $request, ?Department $department = null): array
    {
        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'code' => mb_strtoupper(trim((string) $request->input('code', ''))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required', 'string', 'max:50',
                function (string $attribute, mixed $value, \Closure $fail) use ($department): void {
                    $duplicate = Department::query()
                        ->when($department, fn ($query) => $query->where('id', '<>', $department->id))
                        ->whereRaw('LOWER(code) = ?', [mb_strtolower(trim((string) $value))])
                        ->exists();

                    if ($duplicate) {
                        $fail('The department code has already been taken.');
                    }
                },
            ],
        ]);

        return $validated;
    }

    private function departmentValues(Department $department): array
    {
        return ['name' => $department->name, 'code' => $department->code, 'is_active' => (bool) $department->is_active];
    }
}
