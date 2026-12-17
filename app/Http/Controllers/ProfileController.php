<?php

namespace App\Http\Controllers;

use App\Traits\HasCloudinaryUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    use HasCloudinaryUpload;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Profil berhasil didapatkan',
            'data' => $request->user(),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'email' => ['sometimes', 'required', 'email', 'max:100', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => 'nullable|string|max:20',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'password' => 'sometimes|required|string|min:8',
            'current_password' => 'required_with:password|string',
        ]);

        if (isset($data['password']) && ! Hash::check($data['current_password'], $user->password)) {
            return response()->json(['message' => 'Password saat ini salah'], 422);
        }
        unset($data['current_password']);

        if ($request->hasFile('photo')) {
            if ($user->photo) {
                $this->deleteImage($user->photo);
                // Storage::disk('public')->delete($user->photo);
            }
            $data['photo'] = $this->uploadImage($request->file('photo'), 'laravel-api/photos');
            // $data['photo'] = $request->file('photo')->store('photos', 'public');
        } else {
            unset($data['photo']);
        }

        $user->update($data);

        return response()->json([
            'message' => 'Profil diperbarui',
            'data' => $user->fresh(),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
