<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Gallery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class GalleryController extends Controller
{
    public function index()
    {
        return Inertia::render('Gallery/Index', [
            'images' => Gallery::latest()->paginate(9), // ✅ Pagination added
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:20480',
            'title' => 'nullable|string|max:255',
        ]);

        $file = $request->file('image');
        $filename = uniqid() . '.webp';
        $path = 'gallery/' . $filename;

        $manager = new ImageManager(new Driver());
        $image = $manager->read($file);
        $image->scaleDown(width: 1920);
        $encoded = $image->toWebp(quality: 85);

        Storage::disk('public')->put($path, $encoded);

        Gallery::create([
            'title' => $request->title,
            'image_path' => $path,
        ]);

        return redirect()->back()->with('success', 'Image uploaded & compressed successfully.');
    }

    public function update(Request $request, Gallery $gallery)
    {
        $request->validate([
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:20480',
            'title' => 'nullable|string|max:255',
        ]);

        // যদি নতুন ইমেজ আপলোড করা হয়
        if ($request->hasFile('image')) {
            // পুরনো ইমেজ স্টোরেজ থেকে ডিলিট
            Storage::disk('public')->delete($gallery->image_path);

            $file = $request->file('image');
            $filename = uniqid() . '.webp';
            $path = 'gallery/' . $filename;

            $manager = new ImageManager(new Driver());
            $image = $manager->read($file);
            $image->scaleDown(width: 1920);
            $encoded = $image->toWebp(quality: 85);

            Storage::disk('public')->put($path, $encoded);

            $gallery->image_path = $path;
        }

        // টাইটেল আপডেট
        $gallery->title = $request->title;
        $gallery->save();

        return redirect()->back()->with('success', 'Image updated successfully.');
    }

    public function destroy(Gallery $gallery)
    {
        Storage::disk('public')->delete($gallery->image_path);
        $gallery->delete();

        return redirect()->back()->with('success', 'Image deleted successfully.');
    }
}