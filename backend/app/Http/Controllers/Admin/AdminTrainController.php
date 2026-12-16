<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaginationRequest;
use App\Http\Requests\Admin\SetActiveRequest;
use App\Http\Requests\Admin\StoreCoachRequest;
use App\Http\Requests\Admin\StoreTrainRequest;
use App\Http\Requests\Admin\UpdateTrainRequest;
use App\Http\Resources\CoachResource;
use App\Http\Resources\TrainResource;
use App\Models\Train;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminTrainController extends Controller
{
    public function index(PaginationRequest $request): JsonResponse
    {
        $trains = Train::query()
            ->withCount('coaches')
            ->orderBy('code')
            ->paginate($request->validated()['per_page'] ?? 15);

        return ApiResponse::paginated('Daftar rangkaian berhasil diambil.', $trains, TrainResource::class, $request);
    }

    public function show(Train $train): JsonResponse
    {
        $train->load([
            'coaches' => fn ($query) => $query->withCount('seats')->orderBy('coach_number'),
        ])->loadCount('coaches');

        return ApiResponse::success('Detail rangkaian berhasil diambil.', TrainResource::make($train)->resolve(request()));
    }

    public function store(StoreTrainRequest $request): JsonResponse
    {
        $data = $request->validated();
        $train = Train::create([
            ...$data,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return ApiResponse::success('Rangkaian berhasil ditambahkan.', TrainResource::make($train)->resolve($request), 201);
    }

    public function update(UpdateTrainRequest $request, Train $train): JsonResponse
    {
        $train->fill($request->validated())->save();

        return ApiResponse::success('Rangkaian berhasil diperbarui.', TrainResource::make($train->refresh())->resolve($request));
    }

    public function setActive(SetActiveRequest $request, Train $train): JsonResponse
    {
        $train->is_active = $request->validated('is_active');
        $train->save();

        return ApiResponse::success('Status rangkaian berhasil diperbarui.', TrainResource::make($train->refresh())->resolve($request));
    }

    public function storeCoach(StoreCoachRequest $request, Train $train): JsonResponse
    {
        $data = $request->validated();
        $coach = DB::transaction(function () use ($data, $train) {
            $coach = $train->coaches()->create([
                'coach_number' => $data['coach_number'],
                'class' => $data['class'],
            ]);
            $seatRows = [];

            foreach (range(1, $data['rows']) as $rowNumber) {
                foreach (['A', 'B', 'C', 'D'] as $seatLetter) {
                    $seatRows[] = [
                        'coach_id' => $coach->id,
                        'row_number' => $rowNumber,
                        'seat_letter' => $seatLetter,
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ];
                }
            }

            foreach (array_chunk($seatRows, 100) as $seatChunk) {
                DB::table('seats')->insert($seatChunk);
            }

            return $coach->loadCount('seats');
        });

        return ApiResponse::success('Gerbong beserta kursinya berhasil ditambahkan.', CoachResource::make($coach)->resolve($request), 201);
    }
}
