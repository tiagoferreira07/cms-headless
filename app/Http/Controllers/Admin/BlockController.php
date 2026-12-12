<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\Block;
use App\Blocks\BlockRegistry;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class BlockController extends Controller
{
    /** The components pages can use, with their fields, for the editor's catalogue and forms. */
    public function index(BlockRegistry $registry): JsonResponse
    {
        return response()->json([
            'data' => array_values(array_map(fn (Block $block) => $block->toArray(), $registry->all())),
        ]);
    }
}
