{{-- La ruta raíz (/) utiliza resources/views/landing.blade.php a través de App\Http\Controllers\LandingController. --}}
@include('landing', [
    'plans' => $plans ?? config('commercial.plans'),
    'services' => $services ?? config('commercial.services'),
    'advantages' => $advantages ?? config('commercial.advantages'),
    'considerations' => $considerations ?? config('commercial.considerations'),
    'problems' => $problems ?? config('commercial.problems'),
    'steps' => $steps ?? config('commercial.steps'),
    'faqs' => $faqs ?? config('commercial.faqs'),
])
