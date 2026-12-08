<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Участники пространства. Доступно только админам (см. маршруты).
 */
class WorkspaceUserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $workspace = $request->user()->workspace;

        $users = $workspace->users()
            ->orderBy('users.created_at')
            ->orderBy('users.id')
            ->get();

        return UserResource::collection($users->each(fn (User $user) => $this->loadForList($user, $workspace->id)));
    }

    /**
     * Создаёт участника по почте. Пароль генерируется и возвращается один раз — нигде больше его не узнать.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::enum(WorkspaceRole::class)],
        ]);

        $password = self::generatePassword();

        $workspace = $request->user()->workspace;

        $user = DB::transaction(function () use ($workspace, $data, $password): User {
            $user = new User(['name' => Str::before($data['email'], '@'), 'email' => $data['email'], 'password' => $password]);
            $user->forceFill(['workspace_id' => $workspace->id])->save();
            $workspace->addMember($user, WorkspaceRole::from($data['role']));

            return $user;
        });

        return (new UserResource($this->loadForList($user, $workspace->id)))
            ->additional(['password' => $password])
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, User $user): UserResource
    {
        $this->ensureAnotherMember($request, $user, 'Свою роль изменить нельзя.');

        $role = WorkspaceRole::from($request->validate(['role' => ['required', Rule::enum(WorkspaceRole::class)]])['role']);

        $workspace = $request->user()->workspace;

        if ($workspace->owner_id === $user->id && $role !== WorkspaceRole::Admin) {
            throw ValidationException::withMessages(['role' => 'Владелец пространства всегда остаётся админом.']);
        }

        DB::transaction(function () use ($workspace, $user, $role): void {
            // Блокировка админов пространства: два одновременных понижения не оставят его без админа.
            $admins = $workspace->admins()->lockForUpdate()->pluck('user_id');

            if ($role === WorkspaceRole::Member && $admins->all() === [$user->id]) {
                throw ValidationException::withMessages(['role' => 'В пространстве должен остаться хотя бы один админ.']);
            }

            $workspace->addMember($user, $role);
        });

        return new UserResource($this->loadForList($user, $workspace->id));
    }

    /**
     * Выдаёт участнику новый пароль (восстановления по почте нет) и завершает его сеансы.
     */
    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $this->ensureAnotherMember($request, $user, 'Свой пароль так сбросить нельзя.');

        // Новый пароль открыл бы админу и остальные пространства этого человека.
        if ($user->memberships()->count() > 1) {
            throw ValidationException::withMessages(['user' => 'У пользователя есть и другие пространства — сбросить его пароль отсюда нельзя.']);
        }

        $password = self::generatePassword();
        $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();

        return response()->json(['password' => $password]);
    }

    /**
     * Участник должен быть из пространства админа и не самим админом.
     */
    private function ensureAnotherMember(Request $request, User $user, string $message): void
    {
        abort_if($user->roleIn($request->user()->workspace_id) === null, 404);

        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => $message]);
        }
    }

    /**
     * Данные для строки списка: роль и число форм считаются в пространстве админа, а не во всех пространствах участника.
     */
    private function loadForList(User $user, string $workspaceId): User
    {
        return $user->unsetRelation('memberships')
            ->load('workspace')
            ->loadCount(['forms' => fn (Builder $query) => $query->where('workspace_id', $workspaceId)]);
    }

    private static function generatePassword(): string
    {
        return Str::password(12, symbols: false);
    }
}
