<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">My Miners</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">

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

            {{-- Add miner --}}
            <div class="bg-white shadow rounded p-6">
                <h3 class="font-semibold mb-4">Add a miner</h3>
                <form method="POST" action="{{ route('miners.store') }}" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @csrf
                    <input name="name" value="{{ old('name') }}" placeholder="Name (e.g. Rig 1)" class="border rounded p-2" required>
                    <input name="ip_address" value="{{ old('ip_address') }}" placeholder="IP (e.g. 192.168.1.50)" class="border rounded p-2" required>
                    <input name="pool_url" value="{{ old('pool_url') }}" placeholder="stratum+tcp://pool.example.com:3333" class="border rounded p-2" required>
                    <input name="worker_name" value="{{ old('worker_name') }}" placeholder="Worker (e.g. divya.rig1)" class="border rounded p-2" required>
                    <button class="bg-gray-800 text-white rounded px-4 py-2 md:col-span-2">Add miner</button>
                </form>
            </div>

            {{-- List --}}
            <div class="bg-white shadow rounded p-6">
                <h3 class="font-semibold mb-4">Your miners</h3>

                @forelse ($miners as $miner)
                    <div class="border-t py-4">
                        <div class="font-medium">{{ $miner->name }}</div>
                        <div class="text-sm text-gray-600">
                            IP: {{ $miner->ip_address }} · Worker: {{ $miner->worker_name }}
                        </div>

                        <form method="POST" action="{{ route('miners.pool', $miner) }}" class="flex gap-2 mt-2">
                            @csrf
                            @method('PATCH')
                            <input name="pool_url" value="{{ $miner->pool_url }}" class="border rounded p-2 flex-1" required>
                            <button class="bg-indigo-600 text-white rounded px-4">Change pool</button>
                        </form>
                    </div>
                @empty
                    <p class="text-gray-500">No miners yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
