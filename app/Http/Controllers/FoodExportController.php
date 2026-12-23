<?php

namespace App\Http\Controllers;

use App\Models\Food;
use App\Services\Export\FoodExport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** Downloads every food as an Excel file, for whoever builds the food database (FoodPolicy::export). */
class FoodExportController extends Controller
{
    public function __invoke(Request $request, FoodExport $export): BinaryFileResponse
    {
        abort_unless($request->user()?->can('export', Food::class), 404);

        // Thousands of foods take longer than PHP's usual 30 seconds (measured: about 40 for 4,900 records).
        set_time_limit(300);

        $path = tempnam(sys_get_temp_dir(), 'foods');
        try {
            $export->save($path);
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }

        return response()
            ->download($path, $export->fileName(), [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
            ])
            ->deleteFileAfterSend();
    }
}
