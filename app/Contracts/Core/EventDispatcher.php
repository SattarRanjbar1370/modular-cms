<?php

namespace App\Contracts\Core;

interface EventDispatcher
{
    public function dispatch(object $event): mixed;
}
