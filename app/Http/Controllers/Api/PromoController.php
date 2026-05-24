<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Promo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class PromoController extends Controller
{
    public function __construct()
    {
        // Hanya admin yang boleh melakukan create, update, delete
       // $this->middleware('jwt.auth')->except(['index', 'show', 'validatePromo']);
        // Untuk method yang membutuhkan role admin, kita cek manual
    }

    private function isAdmin($request)
    {
       // $user = $request->get('auth_user');
       return true; // Sementara untuk testing, nanti ganti dengan pengecekan role admin yang sebenarnya 
       //return $user && isset($user['role']) && $user['role'] === 'admin';
    }

    // GET /api/promo?promo_type=...&is_active=...
    public function index(Request $request)
    {
        $query = Promo::query();
        
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->is_active == 'true');
        }
        if ($request->filled('promo_type')) {
            $query->where('promo_type', $request->promo_type);
        }
        
        $promos = $query->orderBy('created_at', 'desc')->paginate(15);
        
        return response()->json($promos);
    }

    // GET /api/promo/{id}
    public function show($id)
    {
        $promo = Promo::findOrFail($id);
        return response()->json($promo);
    }

    // promo-microservice/app/Http/Controllers/Api/PromoController.php

    public function store(Request $request)
    {
        if (!$this->isAdmin($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'discount_type' => 'required|in:percentage,nominal',
            'discount_value' => 'required|numeric|min:0',
            'promo_code' => 'required|string|unique:promos,promo_code',
            'promo_type' => 'required|in:menu,ticket,reservation,event',
            'min_purchase' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'max_usage' => 'nullable|integer|min:1',
            'is_active' => 'boolean',
            'applicable_for' => 'nullable|array',
            // Terima base64
            'banner_image_base64' => 'nullable|string',
            'banner_image_extension' => 'nullable|string|in:jpg,jpeg,png',
        ]);

        $validated['slug'] = Str::slug($validated['title']);
        
        // 🔥 HANDLE BASE64 IMAGE
        if ($request->filled('banner_image_base64')) {
            $imageData = base64_decode($request->banner_image_base64);
            $extension = $request->banner_image_extension ?? 'png';
            $filename = 'promos/' . time() . '_' . uniqid() . '.' . $extension;
            Storage::disk('public')->put($filename, $imageData);
            $validated['banner_image'] = $filename;
        }
        
        $promo = Promo::create($validated);
        
        return response()->json($promo, 201);
    }

    // PUT /api/promo/{id} (admin only)
    public function update(Request $request, $id)
    {
        if (!$this->isAdmin($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $promo = Promo::findOrFail($id);
        
        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'sometimes|string',
            'banner_image' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'discount_type' => 'sometimes|in:percentage,nominal',
            'discount_value' => 'sometimes|numeric|min:0',
            'promo_code' => 'sometimes|string|unique:promos,promo_code,' . $promo->id,
            'promo_type' => 'sometimes|in:menu,ticket,reservation,event',
            'min_purchase' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'start_date' => 'sometimes|date',
            'end_date' => 'sometimes|date|after:start_date',
            'max_usage' => 'nullable|integer|min:1',
            'is_active' => 'boolean',
            'applicable_for' => 'nullable|array'
        ]);
        
        if ($request->hasFile('banner_image')) {
            if ($promo->banner_image) {
                Storage::disk('public')->delete($promo->banner_image);
            }
            $path = $request->file('banner_image')->store('promos', 'public');
            $validated['banner_image'] = $path;
        }
        
        $promo->update($validated);
        
        return response()->json($promo);
    }

    // DELETE /api/promo/{id} (admin only)
    public function destroy(Request $request, $id)
    {
        if (!$this->isAdmin($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        
        $promo = Promo::findOrFail($id);
        if ($promo->banner_image) {
            Storage::disk('public')->delete($promo->banner_image);
        }
        $promo->delete();
        
        return response()->json(['message' => 'Promo deleted']);
    }

    // POST /api/promo/validate (untuk customer/service lain)
    public function validatePromo(Request $request)
    {
        $request->validate([
            'promo_code' => 'required|string',
            'total_amount' => 'required|numeric|min:0'
        ]);

        $promo = Promo::where('promo_code', $request->promo_code)
            ->where('is_active', true)
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now())
            ->first();

        if (!$promo) {
            return response()->json([
                'valid' => false,
                'message' => 'Promo code invalid or expired'
            ]);
        }

        if ($promo->max_usage !== null && $promo->used_count >= $promo->max_usage) {
            return response()->json([
                'valid' => false,
                'message' => 'Promo code has reached maximum usage'
            ]);
        }

        $discount = $promo->calculateDiscount($request->total_amount);
        
        return response()->json([
            'valid' => true,
            'promo' => $promo,
            'discount_amount' => $discount,
            'final_amount' => $request->total_amount - $discount
        ]);
    }
}