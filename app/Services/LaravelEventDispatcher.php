<?php

namespace App\Services;

use App\Contracts\Core\EventDispatcher;

class LaravelEventDispatcher implements EventDispatcher
{
    public function dispatch(object $event): mixed
    {
        return event($event);
    }
}
