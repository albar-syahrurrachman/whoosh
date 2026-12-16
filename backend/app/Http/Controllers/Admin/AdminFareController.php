<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaginationRequest;
use App\Http\Requests\Admin\StoreFareRequest;
use App\Http\Requests\Admin\UpdateFareRequest;
use App\Http\Resources\FareResource;
use App\Models\Fare;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdminFareController extends Controller
{
    public function index(PaginationRequest $request): JsonResponse
    {
        $fares = Fare::query()
            ->with(['originStation', 'destinationStation'])
            ->orderByDesc('price')
            ->orderBy('origin_station_id')
            ->orderBy('destination_station_id')
            ->paginate($request->validated()['per_page'] ?? 15);

        return ApiResponse::paginated('Daftar tarif berhasil diambil.', $fares, FareResource::class, $request);
    }

    public function store(StoreFareRequest $request): JsonResponse
    {
        $fare = Fare::create($request->validated())->load(['originStation', 'destinationStation']);

        return ApiResponse::success('Tarif berhasil ditambahkan.', FareResource::make($fare)->resolve($request), 201);
    }

    public function update(UpdateFareRequest $request, Fare $fare): JsonResponse
    {
        $fare->fill($request->validated())->save();
        $fare->load(['originStation', 'destinationStation']);

        return ApiResponse::success('Tarif berhasil diperbarui.', FareResource::make($fare)->resolve($request));
    }
}
