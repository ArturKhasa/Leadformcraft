<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Http\Resources\UserResource;
use App\Models\User;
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
        $users = $request->user()->workspace->users()
            ->with('workspace')
            ->withCount('forms')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return UserResource::collection($users);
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

        $user = new User(['name' => Str::before($data['email'], '@'), 'email' => $data['email'], 'password' => $password]);
        $user->forceFill(['workspace_id' => $request->user()->workspace_id, 'role' => $data['role']])->save();

        return (new UserResource($user->load('workspace')->loadCount('forms')))
            ->additional(['password' => $password])
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, User $user): UserResource
    {
        $this->ensureAnotherMember($request, $user, 'Свою роль изменить нельзя.');

        $role = WorkspaceRole::from($request->validate(['role' => ['required', Rule::enum(WorkspaceRole::class)]])['role']);

        DB::transaction(function () use ($user, $role): void {
            // Блокировка админов пространства: два одновременных понижения не оставят его без админа.
            $admins = $user->workspace->admins()->lockForUpdate()->pluck('id');

            if ($role === WorkspaceRole::Member && $admins->all() === [$user->id]) {
                throw ValidationException::withMessages(['role' => 'В пространстве должен остаться хотя бы один админ.']);
            }

            $user->forceFill(['role' => $role])->save();
        });

        return new UserResource($user->load('workspace')->loadCount('forms'));
    }

    /**
     * Выдаёт участнику новый пароль (восстановления по почте нет) и завершает его сеансы.
     */
    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $this->ensureAnotherMember($request, $user, 'Свой пароль так сбросить нельзя.');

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
        abort_unless($user->workspace_id === $request->user()->workspace_id, 404);

        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => $message]);
        }
    }

    private static function generatePassword(): string
    {
        return Str::password(12, symbols: false);
    }
}
