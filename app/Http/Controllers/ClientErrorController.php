<?php

namespace App\Http\Controllers;

use App\Http\Requests\Monitoring\ClientErrorRequest;
use App\Services\Monitoring\ActivityMonitor;
use Illuminate\Http\Response;

class ClientErrorController extends Controller
{
    public function __construct(private ActivityMonitor $activityMonitor) {}

    public function store(ClientErrorRequest $request): Response
    {
        $this->activityMonitor->clientError($request->validated(), $request);

        return response()->noContent();
    }
}
