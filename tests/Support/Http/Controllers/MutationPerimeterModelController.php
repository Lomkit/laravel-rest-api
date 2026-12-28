<?php

namespace Lomkit\Rest\Tests\Support\Http\Controllers;

use Lomkit\Rest\Http\Controllers\Controller;
use Lomkit\Rest\Tests\Support\Rest\Resources\MutationPerimeterModelResource;

class MutationPerimeterModelController extends Controller
{
    public static $resource = MutationPerimeterModelResource::class;
}
