<?php

namespace App\Http\Controllers\PublicController;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        try {
            $query = Product::with(['colors', 'category', 'subcategory']);

            // Filter by both category and subcategory
            if ($request->has('category_id')) {
                $query->where('category_id', $request->category_id);
            }
            if ($request->has('subcategory_id')) {
                $query->where('subcategory_id', $request->subcategory_id);
            }

            // Exclude current product
            if ($request->has('exclude')) {
                $query->where('id', '!=', $request->exclude);
            }

            // Add random ordering for similar products
            $query->inRandomOrder();

            $products = $query->latest()->get()->filter(function($product) {
                // Filter out products with total stock less than 1
                $sizes = is_string($product->sizes) ? json_decode($product->sizes, true) : $product->sizes;
                $totalStock = collect($sizes ?: [])->sum('stock');
                return $totalStock >= 1 && $product->is_published;
            })->map(function($product) {
                $color = $product->colors->first();
                $sizes = is_string($product->sizes) ? json_decode($product->sizes, true) : $product->sizes;

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'sku_code' => $product->sku_code,
                    'description' => $product->description,
                    'image' => $color ? $color->cover_image : null,
                    'images' => $color ? array_merge([$color->cover_image], (array)$color->other_images) : [],
                    'category' => $product->category->name,
                    'category_id' => $product->category_id,
                    'subcategory' => $product->subcategory ? $product->subcategory->name : null,
                    'subcategory_id' => $product->subcategory_id,
                    'badge' => $product->badge,
                    'colors' => $product->colors->map(function($color) {
                        return [
                            'name' => $color->color,
                            'main_image' => $color->cover_image,
                            'gallery' => $color->other_images
                        ];
                    }),
                    'size_prices' => array_map(function($size) {
                        return [
                            'size' => $size['size'] ?? '',
                            'price' => isset($size['selling_price']) ? (float)$size['selling_price'] : 0,
                            'mrp' => isset($size['mrp']) ? (float)$size['mrp'] : 0,
                            'stock' => isset($size['stock']) ? (int)$size['stock'] : 0
                        ];
                    }, $sizes ?: []),
                    'tax_percentage' => $product->tax_percentage,
                    'min_quantity_for_discount' => $product->min_quantity_for_discount,
                    'discounted_price' => $product->discounted_price,
                    'weight' => $product->weight,
                    'weight_unit' => $product->weight_unit,
                    'is_published' => (bool)$product->is_published,
                    'created_at' => $product->created_at->format('Y-m-d H:i:s'),
                    'status' => $this->getProductStatus($product, $sizes)
                ];
            });

            // Apply limit after filtering if specified
            if ($request->has('limit')) {
                $products = $products->take($request->limit);
            }

            return response()->json($products->values());
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    public function show($id)
    {
        try {
            $product = Product::with(['colors', 'category', 'subcategory'])
                ->findOrFail($id);

            $sizes = is_string($product->sizes) ? json_decode($product->sizes, true) : $product->sizes;

            return response()->json([
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'sku_code' => $product->sku_code,
                'description' => $product->description,
                'image' => $product->colors->first()?->cover_image,
                'images' => $product->colors->flatMap(function($color) {
                    return array_merge([$color->cover_image], (array)$color->other_images);
                })->unique()->values(),
                'category' => [
                    'id' => $product->category->id,
                    'name' => $product->category->name
                ],
                'subcategory' => $product->subcategory ? [
                    'id' => $product->subcategory->id,
                    'name' => $product->subcategory->name
                ] : null,
                'badge' => $product->badge,
                'colors' => $product->colors->map(function($color) {
                    return [
                        'name' => $color->color,
                        'main_image' => $color->cover_image,
                        'gallery' => $color->other_images
                    ];
                }),
                'size_prices' => array_map(function($size) {
                    return [
                        'size' => $size['size'] ?? '',
                        'price' => isset($size['selling_price']) ? (float)$size['selling_price'] : 0,
                        'mrp' => isset($size['mrp']) ? (float)$size['mrp'] : 0,
                        'stock' => isset($size['stock']) ? (int)$size['stock'] : 0
                    ];
                }, $sizes ?: []),
                'status' => $this->calculateStockStatus($sizes ?: []),
                'weight' => [
                    'value' => $product->weight,
                    'unit' => $product->weight_unit
                ],
                'created_at' => $product->created_at->format('Y-m-d H:i:s')
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Product not found'], 404);
        }
    }

    public function getReviews($id)
    {
        $product = Product::findOrFail($id);
        $reviews = $product->reviews()
            ->with('user')
            ->orderBy('created_at', 'desc')
            ->get();
            
        $stats = [
            'average' => $reviews->avg('rating') ?? 0,
            'total' => $reviews->count(),
            'distribution' => [
                5 => $reviews->where('rating', 5)->count(),
                4 => $reviews->where('rating', 4)->count(),
                3 => $reviews->where('rating', 3)->count(),
                2 => $reviews->where('rating', 2)->count(),
                1 => $reviews->where('rating', 1)->count(),
            ]
        ];

        return response()->json([
            'reviews' => $reviews,
            'stats' => $stats
        ]);
    }

    private function getProductStatus($product, $sizes)
    {
        $totalStock = collect($sizes ?: [])->sum('stock');
        if (!$product->is_published) return 'inactive';
        if ($totalStock <= 0) return 'out_of_stock';
        if ($totalStock <= 20) return 'low_stock';
        return 'in_stock';
    }

    private function calculateStockStatus($sizes)
    {
        $totalStock = collect($sizes)->sum('stock');
        if ($totalStock <= 0) return 'out_of_stock';
        if ($totalStock <= 20) return 'low_stock';
        return 'in_stock';
    }
}
