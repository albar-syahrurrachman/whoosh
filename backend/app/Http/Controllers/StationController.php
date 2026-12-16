<?php

namespace App\Http\Controllers;

use App\Models\Station;
use Illuminate\Http\JsonResponse;

class StationController extends Controller
{
    public function index(): JsonResponse
    {
        $stations = Station::query()
            ->where('is_active', true)
            ->orderBy('line_order')
            ->get(['code', 'name', 'city', 'line_order']);

        return response()->json([
            'success' => true,
            'message' => 'Stasiun berhasil diambil.',
            'data' => $stations,
        ]);
    }
}
