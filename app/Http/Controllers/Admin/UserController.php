<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Roles;
use App\Http\Requests\Admin\User\UserStoreRequest;
use App\Http\Requests\Admin\User\UserUpdateRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\UserService;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Throwable;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return Factory|View|Application
     */
    public function index(Request $request)
    {
        $search = $request->get('search');

        if (!$search) {
            $search = [
                'name'       => null,
                'phone'      => null,
                'email'      => null,
                'role_id'    => null,
                'start_date' => null,
                'end_date'   => null,
            ];
        }

        Session::put('users_url', request()->fullUrl());

        return view('admin.users.index')
            ->with('users', User::search($search)->whereNotIn('id', [1])->latest()->paginate(100)->appends(request()->query()))
            ->with('roles', Role::all())
            ->with('search', $search);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Application|Factory|View
     */
    public function create()
    {
        return view('admin.users.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param UserStoreRequest $request
     * @return RedirectResponse
     * @throws Throwable
     */
    public function store(UserStoreRequest $request): RedirectResponse
    {
        $input             = $request->validated();
        $input['password'] = Hash::make($input['password']);

        $user = User::query()->create($input);

        throw_unless($user, new BadRequestException(__('Ошибка при создании Пользователя')));

        session()->flash('success', __('Пользователь успешно создан'));

        return redirect()->route('admin.users.index');
    }

    /**
     * Display the specified resource.
     *
     * @param User $user
     * @return Response
     */
    public function show(User $user)
    {
        //
    }

    /** Поддержка убирает фото профиля по просьбе пользователя (сам он может это и в профиле). */
    public function deleteAvatar(User $user, UserService $userService): RedirectResponse
    {
        $userService->deleteAvatar($user);

        session()->flash('success', __('Фото профиля удалено'));

        return redirect()->route('admin.users.edit', $user);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param User $user
     * @return Application|Factory|View
     */
    public function edit(User $user)
    {
        return view('admin.users.edit', compact('user'))
            ->with('roles', Role::all())
            ->with('disabled', Auth::user()->hasRole(Roles::MODERATOR) ? 'disabled' : '');
    }

    /**
     * Update the specified resource in storage.
     *
     * @param UserUpdateRequest $request
     * @param User $user
     * @return Application|RedirectResponse|Redirector
     * @throws Throwable
     */
    public function update(UserUpdateRequest $request, User $user): Application|Redirector|RedirectResponse
    {
        if ($request->isNotFilled('password')) {
            $input = $request->only('name', 'email', 'description', 'phone');
        } else {
            $input             = $request->validated();
            $input['password'] = Hash::make($input['password']);
        }
        $input['is_blocked'] = $request->has('is_blocked') ? 1 : 0;
        $updated             = $user->update($input);

        throw_unless($updated, new BadRequestException(__('Ошибка при редактировании Пользователя')));

        session()->flash('success', __('Пользователь успешно отредактирован'));

        if ($usersUrl = session('users_url')) {
            return redirect($usersUrl);
        }

        return redirect()->route('admin.users.index');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param User $user
     * @return RedirectResponse
     * @throws Throwable
     */
    public function destroy(User $user)
    {
        // Free the phone/email on normal deletion so the person can register
        // again, but keep them reserved for blocked accounts (e.g. banned
        // employers) so they cannot. The `deleted_<id>_` prefix keeps the
        // mangled value unique — the phone/email unique index also covers
        // soft-deleted rows, so a bare `deleted_<phone>` would collide the
        // second time the same number is deleted.
        if (! $user->is_blocked) {
            $user->update([
                'phone' => 'deleted_' . $user->id . '_' . $user->phone,
                'email' => $user->email ? 'deleted_' . $user->id . '_' . $user->email : $user->email,
            ]);
        }

        $deleted = $user->delete();
        throw_unless($deleted, new BadRequestException(__('Ошибка при удалении Пользователя')));

        session()->flash('success', __('Пользователь успешно удален'));

        return redirect()->route('admin.users.index');
    }

    public function search(Request $request): JsonResponse
    {
        $search = $request->get('q');

        $users = User::query()
            ->when($search, function($query) use ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->select('id', 'name', 'email', 'phone')
            ->limit(20)
            ->get();

        $results = $users->map(function($user) {
            return [
                'id' => $user->id,
                'text' => $user->name . ' (' . $user->email . ')',
                'email' => $user->email,
                'phone' => $user->phone ?? 'Не указан'
            ];
        });

        return response()->json([
            'results' => $results,
            'pagination' => ['more' => false]
        ]);
    }

    public function info(User $user): JsonResponse
    {
        return response()->json(
            $user->only(['id', 'name', 'email', 'phone'])
        );
    }

}
