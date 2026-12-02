<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email', ''))),
            'phone' => filled($request->input('phone')) ? trim((string) $request->input('phone')) : null,
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->getKey()),
            ],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9][0-9\s().-]{5,30}[0-9]$/'],
            'current_password' => ['required_with:password', 'current_password'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'name.required' => __('Nama lengkap wajib diisi.'),
            'name.max' => __('Nama lengkap maksimal 100 karakter.'),
            'email.required' => __('Alamat email wajib diisi.'),
            'email.email' => __('Masukkan alamat email dengan format yang benar.'),
            'email.max' => __('Alamat email terlalu panjang.'),
            'email.unique' => __('Alamat email ini sudah digunakan.'),
            'phone.max' => __('Nomor telepon maksimal 32 karakter.'),
            'phone.regex' => __('Masukkan nomor telepon yang valid.'),
            'current_password.required_with' => __('Masukkan kata sandi saat ini untuk mengganti kata sandi.'),
            'current_password.current_password' => __('Kata sandi saat ini tidak sesuai.'),
            'password.min' => __('Kata sandi minimal 8 karakter.'),
            'password.confirmed' => __('Konfirmasi kata sandi tidak sama.'),
            'password.different' => __('Kata sandi baru harus berbeda dari kata sandi saat ini.'),
        ]);

        $emailChanged = $validated['email'] !== Str::lower((string) $user->email);
        $user->name = trim($validated['name']);
        $user->email = $validated['email'];
        $user->phone = $validated['phone'] ?? null;

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        if (filled($validated['password'] ?? null)) {
            $user->password = Hash::make($validated['password']);
            $user->remember_token = Str::random(60);
        }

        $user->save();

        return redirect()
            ->route('profile.edit')
            ->with('status', __('Profil berhasil diperbarui.'))
            ->with('alert_type', 'success');
    }
}
