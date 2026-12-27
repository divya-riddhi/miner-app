<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/*
 * Why a PHP file renamed to .jpg can never run here:
 *  1. Validation checks the real content (finfo + getimagesize), not the name or the browser's Content-Type.
 *  2. The image is decoded and re-encoded with GD. Only pixels survive, so PHP hidden in EXIF/comments
 *     or appended to a real JPEG (polyglot) is thrown away.
 *  3. The file name is a random UUID with a fixed .jpg extension. The client's name is never used.
 *  4. It is stored on the private "local" disk (storage/app/private), outside public/, so the web
 *     server cannot reach it, let alone hand it to PHP.
 *  5. It is served through this controller as image/jpeg with nosniff, so the browser can't treat it as anything else.
 */
class AvatarController extends Controller
{
    public function edit(Request $request)
    {
        return view('avatar.edit', ['user' => $request->user()]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'avatar' => [
                'required',
                'file',
                'max:2048', // KB
                'mimes:jpg,jpeg,png,webp', // detected from file content, not the extension
                'dimensions:max_width=4000,max_height=4000', // also blocks decompression bombs before GD loads it
            ],
        ]);

        $image = @imagecreatefromstring(file_get_contents($request->file('avatar')->getRealPath()));

        if ($image === false) {
            throw ValidationException::withMessages(['avatar' => 'The file is not a valid image.']);
        }

        // Re-encode: the output contains only pixel data
        ob_start();
        imagejpeg($image, null, 85);
        $jpeg = ob_get_clean();

        $path = 'avatars/'.Str::uuid().'.jpg';
        Storage::disk('local')->put($path, $jpeg);

        $user = $request->user();

        if ($user->avatar_path) {
            Storage::disk('local')->delete($user->avatar_path);
        }

        $user->forceFill(['avatar_path' => $path])->save();

        return back()->with('status', 'Profile picture updated.');
    }

    public function show(Request $request)
    {
        $path = $request->user()->avatar_path;

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'avatar.jpg', [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
