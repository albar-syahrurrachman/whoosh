<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaginationRequest;
use App\Http\Requests\Admin\SetActiveRequest;
use App\Http\Requests\Admin\StoreStationRequest;
use App\Http\Requests\Admin\UpdateStationRequest;
use App\Http\Resources\StationResource;
use App\Models\Station;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdminStationController extends Controller
{
    public function index(PaginationRequest $request): JsonResponse
    {
        $stations = Station::query()
            ->orderBy('line_order')
            ->paginate($request->validated()['per_page'] ?? 15);

        return ApiResponse::paginated('Daftar stasiun berhasil diambil.', $stations, StationResource::class, $request);
    }

    public function show(Station $station): JsonResponse
    {
        return ApiResponse::success('Detail stasiun berhasil diambil.', StationResource::make($station)->resolve(request()));
    }

    public function store(StoreStationRequest $request): JsonResponse
    {
        $station = Station::create([
            ...$request->validated(),
            'is_active' => $request->validated()['is_active'] ?? true,
        ]);

        return ApiResponse::success('Stasiun berhasil ditambahkan.', StationResource::make($station)->resolve($request), 201);
    }

    public function update(UpdateStationRequest $request, Station $station): JsonResponse
    {
        $data = $request->validated();

        if ($station->scheduleStops()->exists()) {
            if (
                (isset($data['code']) && $data['code'] !== $station->code) ||
                (isset($data['line_order']) && (int) $data['line_order'] !== $station->line_order)
            ) {
                abort(409);
            }
        }

        $station->fill($data)->save();

        return ApiResponse::success('Stasiun berhasil diperbarui.', StationResource::make($station->refresh())->resolve($request));
    }

    public function setActive(SetActiveRequest $request, Station $station): JsonResponse
    {
        $station->is_active = $request->validated('is_active');
        $station->save();

        return ApiResponse::success('Status stasiun berhasil diperbarui.', StationResource::make($station->refresh())->resolve($request));
    }
}
