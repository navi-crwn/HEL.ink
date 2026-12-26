<x-hop::footer
    app="hub"
    name="HEL.ink"
    tagline="One hop to every app."
    repo="https://github.com/navi-crwn/HEL.ink"
    featuresUrl="{{ route('home') }}#apps"
    statusUrl="{{ route('status') }}"
    :feedbackUrl="\App\Support\Feedback::hubLink()"
>
    <x-slot:brand><div class="coss-footer-brand"><img src="{{ route('brand.favicon') }}" alt="" width="28" height="28"><span><b class="hop-name hop-name-hub">HOP ID</b> · HEL.ink</span></div></x-slot:brand>
</x-hop::footer>
