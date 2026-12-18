<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Shipment Tracking Result | APMDCNG</title>

    <meta name="description"
        content="View your APMDC cargo status, rotation number, vessel details and shipment journey.">
    <meta name="robots" content="noindex">

    @vite('resources/css/app.css')

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
    </style>
</head>

<body class="bg-[#FAFAFA] text-gray-800 antialiased">

    @include('partials.nav')

    {{-- Header --}}
    <section class="relative bg-[#303791] pt-36 pb-28 overflow-hidden">
        <div class="absolute inset-0 opacity-10">
            <div class="absolute -right-20 -top-20 w-96 h-96 rounded-full border border-white/30"></div>
            <div class="absolute -left-20 bottom-0 w-80 h-80 rounded-full border border-white/20"></div>
        </div>

        <div class="container mx-auto px-6 relative z-10">
            <div class="max-w-5xl mx-auto text-center text-white">
                <span class="inline-flex items-center gap-2 bg-white/10 border border-white/20 px-5 py-2 rounded-full text-sm font-semibold tracking-wider">
                    <i class="fas fa-location-dot text-[#EA222F]"></i>
                    SHIPMENT TRACKING
                </span>

                <h1 class="text-3xl md:text-5xl font-bold mt-6 mb-5">Cargo Tracking Result</h1>

                <p class="text-white/75 text-lg">
                    {{ $result['reference_label'] }}:
                    <strong class="text-white">{{ $result['reference'] }}</strong>
                </p>
            </div>
        </div>
    </section>

    <main class="relative -mt-16 pb-20">
        <div class="container mx-auto px-6">
            <div class="max-w-6xl mx-auto">

                {{-- Current status --}}
                <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-6 md:p-8 mb-8">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-6">
                        <div>
                            <p class="text-sm uppercase tracking-wider text-gray-500 font-semibold mb-2">Current Status</p>
                            <div class="flex items-center gap-3">
                                <span class="w-4 h-4 rounded-full bg-[#EA222F] animate-pulse"></span>
                                <h2 class="text-2xl md:text-3xl font-bold text-[#303791] uppercase">{{ $result['status'] }}</h2>
                            </div>
                        </div>

                        @if($result['eta'])
                            <div class="flex items-center gap-4 bg-[#303791]/5 rounded-xl px-6 py-4">
                                <div class="w-12 h-12 rounded-full bg-[#303791] text-white flex items-center justify-center">
                                    <i class="fas fa-calendar-check"></i>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-wider text-gray-500 font-semibold">Estimated Arrival</p>
                                    <p class="font-bold text-[#303791]">{{ $result['eta']->format('d F Y') }}</p>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                @if($result['pending'])
                    {{-- Registered, not yet released by Front Desk --}}
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-8 md:p-12 text-center">
                        <div class="w-16 h-16 mx-auto mb-5 rounded-full bg-[#303791]/10 flex items-center justify-center">
                            <i class="fas fa-file-circle-check text-2xl text-[#303791]"></i>
                        </div>
                        <h3 class="font-bold text-xl text-gray-800 mb-2">Your cargo is registered</h3>
                        <p class="text-gray-500 max-w-lg mx-auto">
                            We have received the details for this bill of lading and our team is completing the
                            documentation. Full tracking, including your rotation number, will be available here shortly.
                        </p>
                    </div>
                @else
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                        <div class="lg:col-span-2 space-y-8">
                            @foreach([
                                ['title' => 'Your Cargo', 'subtitle' => 'What is on your bill of lading', 'icon' => 'fa-box', 'items' => $result['cargo']],
                                ['title' => 'Shipment Information', 'subtitle' => 'Container, vessel and clearance details', 'icon' => 'fa-ship', 'items' => $result['transport']],
                            ] as $section)
                                @continue(empty($section['items']))

                                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 md:p-8">
                                    <div class="flex items-center gap-3 mb-8">
                                        <div class="w-11 h-11 rounded-xl bg-[#303791]/10 flex items-center justify-center">
                                            <i class="fas {{ $section['icon'] }} text-[#303791]"></i>
                                        </div>
                                        <div>
                                            <h2 class="text-xl font-bold">{{ $section['title'] }}</h2>
                                            <p class="text-sm text-gray-500">{{ $section['subtitle'] }}</p>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                        @foreach($section['items'] as $label => $value)
                                            <div>
                                                <p class="text-xs uppercase tracking-wider text-gray-400 font-semibold mb-1">{{ $label }}</p>
                                                <p class="font-semibold text-gray-800 {{ $label === 'Rotation Number' ? 'font-mono text-[#303791]' : '' }}">{{ $value }}</p>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        {{-- Help --}}
                        <div>
                            <div class="bg-gradient-to-br from-[#303791] to-[#252b73] rounded-2xl shadow-sm p-6 md:p-8 text-white">
                                <div class="w-12 h-12 rounded-xl bg-white/10 flex items-center justify-center mb-6">
                                    <i class="fas fa-headset text-xl"></i>
                                </div>
                                <h3 class="text-xl font-bold mb-3">Need Assistance?</h3>
                                <p class="text-white/70 text-sm leading-relaxed mb-8">
                                    If you need more information about this cargo, our logistics team is ready to assist you.
                                    Please quote your {{ strtolower($result['reference_label']) }}.
                                </p>
                                <a href="{{ route('contact.show') }}"
                                    class="inline-flex items-center justify-center gap-2 w-full bg-[#EA222F] hover:bg-[#d11a26] text-white font-semibold px-5 py-3.5 rounded-lg transition">
                                    Contact APMDC
                                    <i class="fas fa-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                    </div>

                    {{-- Timeline --}}
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 md:p-8 mt-8">
                        <div class="mb-8">
                            <p class="text-sm uppercase tracking-wider text-[#EA222F] font-semibold mb-1">Shipment Journey</p>
                            <h2 class="text-2xl font-bold">Tracking Timeline</h2>
                            <p class="text-sm text-gray-500">Follow the progress of your cargo.</p>
                        </div>

                        @if($result['events']->isNotEmpty())
                            <div class="relative">
                                <div class="absolute left-[19px] top-2 bottom-2 w-px bg-gray-200"></div>

                                <div class="space-y-8">
                                    @foreach($result['events'] as $index => $event)
                                        <div class="relative flex gap-5">
                                            <div class="relative z-10 w-10 h-10 rounded-full flex-shrink-0 flex items-center justify-center {{ $index === 0 ? 'bg-[#EA222F] text-white shadow-lg shadow-red-200' : 'bg-[#303791]/10 text-[#303791]' }}">
                                                <i class="fas {{ $index === 0 ? 'fa-location-dot' : 'fa-check' }}"></i>
                                            </div>

                                            <div class="flex-1 pb-1">
                                                <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-2">
                                                    <div>
                                                        <h3 class="font-bold text-lg {{ $index === 0 ? 'text-[#303791]' : 'text-gray-800' }}">{{ $event->status }}</h3>
                                                        @if($event->location)
                                                            <p class="text-sm text-[#EA222F] font-medium mt-1">
                                                                <i class="fas fa-location-dot mr-1"></i>{{ $event->location }}
                                                            </p>
                                                        @endif
                                                    </div>
                                                    <p class="text-sm text-gray-500 whitespace-nowrap">{{ $event->event_date->copy()->setTimezone(config('shipments.display_timezone'))->format('d F Y, h:i A') }}</p>
                                                </div>

                                                @if($event->description)
                                                    <p class="text-gray-600 mt-2 text-sm leading-relaxed">{{ $event->description }}</p>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <div class="text-center py-12">
                                <div class="w-16 h-16 mx-auto mb-5 rounded-full bg-gray-100 flex items-center justify-center">
                                    <i class="fas fa-clock text-2xl text-gray-400"></i>
                                </div>
                                <h3 class="font-bold text-lg text-gray-700 mb-2">Tracking Updates Pending</h3>
                                <p class="text-gray-500 text-sm max-w-md mx-auto">Updates will appear here as your cargo moves.</p>
                            </div>
                        @endif
                    </div>
                @endif

                <div class="text-center mt-10">
                    <a href="{{ route('tracking.index') }}"
                        class="inline-flex items-center gap-2 text-[#303791] font-semibold hover:text-[#EA222F] transition">
                        <i class="fas fa-arrow-left"></i>
                        Track Another Shipment
                    </a>
                </div>
            </div>
        </div>
    </main>

    @include('partials.footer')
    @include('partials.whatsapp')
</body>

</html>
