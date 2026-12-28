<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class GuestLayout extends Component
{
    /** What the browser tab says, as an attribute or as a slot of that name. */
    public function __construct(public ?string $title = null) {}

    public function render(): View
    {
        return view('layouts.guest');
    }
}
