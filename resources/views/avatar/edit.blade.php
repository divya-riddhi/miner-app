<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Profile picture</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('status'))
                <div class="p-3 bg-green-100 text-green-800 rounded">{{ session('status') }}</div>
            @endif

            @if ($errors->any())
                <div class="p-3 bg-red-100 text-red-800 rounded">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <div class="bg-white shadow rounded p-6 flex items-center gap-6">
                @if ($user->avatar_path)
                    <img src="{{ route('avatar.show') }}?v={{ md5($user->avatar_path) }}" alt="Profile picture" class="w-24 h-24 rounded-full object-cover">
                @else
                    <div class="w-24 h-24 rounded-full bg-gray-200"></div>
                @endif

                <form method="POST" action="{{ route('avatar.update') }}" enctype="multipart/form-data" class="flex flex-col gap-3">
                    @csrf
                    <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required>
                    <p class="text-sm text-gray-500">JPG, PNG or WebP, max 2 MB.</p>
                    <button class="bg-gray-800 text-white rounded px-4 py-2 w-max">Upload</button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
