<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Transaction;
use App\Services\CloudinaryImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /**
     * Display a paginated listing of the products.
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        $sortField = in_array($request->query('sort'), ['id', 'name', 'price', 'quantity_available'], true) ? $request->query('sort') : 'name';
        $sortDirection = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 120) : '';
        $category = in_array($request->query('category'), ['Beverages', 'Snacks', 'Biscuits', 'Dairy', 'Other'], true)
            ? $request->query('category') : '';

        $products = Product::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->orderBy($sortField, $sortDirection)->paginate(10)->withQueryString();

        return view('products.index', compact('products', 'sortField', 'sortDirection', 'search', 'category'));
    }

    /**
     * Show the form for creating a new product.
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        return view('products.create');
    }

    /**
     * Store a newly created product in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request, CloudinaryImageService $images)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'category' => ['nullable', Rule::in(['Beverages', 'Snacks', 'Biscuits', 'Dairy', 'Other'])],
            'price' => 'required|numeric|min:0.01',
            'quantity_available' => 'required|integer|min:0',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $product = Product::create(collect($data)->except('image')->merge(['category' => $data['category'] ?? 'Other'])->all());

        if ($request->hasFile('image')) {
            try {
                $images->replace($product, $request->file('image'), 'products');
            } catch (\Throwable $exception) {
                $product->delete();

                return back()->withInput()->withErrors(['image' => 'The image could not be uploaded. Check Cloudinary configuration and try again.']);
            }
        }

        return redirect()->route('products.index')->with('success', 'Product created successfully.');
    }

    public function edit($id)
    {
        $product = Product::findOrFail($id);
        return view('products.edit', compact('product'));
    }

    public function update(Request $request, $id, CloudinaryImageService $images)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'category' => ['nullable', Rule::in(['Beverages', 'Snacks', 'Biscuits', 'Dairy', 'Other'])],
            'price' => 'required|numeric|min:0.01',
            'quantity_available' => 'required|integer|min:0',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'remove_image' => 'sometimes|boolean',
        ]);

        $product = Product::findOrFail($id);

        try {
            if ($request->hasFile('image')) {
                $images->replace($product, $request->file('image'), 'products');
            } elseif ($request->boolean('remove_image')) {
                $images->remove($product);
            }
        } catch (\Throwable $exception) {
            return back()->withInput()->withErrors(['image' => 'The image could not be changed. Check Cloudinary configuration and try again.']);
        }

        $product->update(collect($data)->except(['image', 'remove_image'])->all());

        return redirect()->route('products.index')->with('success', 'Product updated successfully.');
    }

    public function destroy($id, CloudinaryImageService $images)
    {
        $product = Product::findOrFail($id);
        // A global catalog delete would cascade through machine stock and erase alert incidents.
        if (\App\Models\MachineProductStock::where('product_id', $product->id)->exists()
            || \App\Models\LowStockAlert::where('product_id', $product->id)->exists()) {
            return back()->withErrors(['product' => 'This product has machine stock or alert history, so its catalog record must be kept.']);
        }
        $publicId = $product->image_public_id;
        $product->delete();
        $images->deleteQuietly($publicId);

        return redirect()->route('products.index')->with('success', 'Product deleted successfully.');
    }

    /**
     * Show the form for purchasing a product.
     *
     * @param  int  $id
     * @return \Illuminate\View\View
     */
    public function purchaseView($id)
    {
        $product = Product::findOrFail($id);
        return view('products.purchase', compact('product'));
    }

    /**
     * Handle the purchase of a product.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function purchase(Request $request, $id)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $product = Product::findOrFail($id);

        if ($product->quantity_available < $request->quantity) {
            return redirect()->back()->with('error', 'Not enough quantity available.');
        }

        $totalPrice = $product->price * $request->quantity;

        DB::beginTransaction();

        try {
            // Update product quantity
            $product->quantity_available -= $request->quantity;
            $product->save();

            // Log the transaction
            Transaction::create([
                'user_id' => Auth::user()->id,
                'product_id' => $product->id,
                'quantity' => $request->quantity,
                'total_price' => $totalPrice,
            ]);

            DB::commit();

            return redirect()->route('dashboard')->with('success', 'Product purchased successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Failed to process the purchase. Please try again.');
        }
    }
}
