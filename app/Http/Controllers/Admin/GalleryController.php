<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Gallery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Services\ImageStore;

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
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'title' => 'nullable|string|max:255',
        ]);

        $path = ImageStore::store($request->file('image'), 'gallery', 1600, 350);

        Gallery::create([
            'title'      => $request->title,
            'image_path' => $path,
            'thumb_path' => ImageStore::thumb($path),
        ]);

        return redirect()->back()->with('success', 'Image uploaded & compressed successfully.');
    }

    public function update(Request $request, Gallery $gallery)
    {
        $request->validate([
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'title' => 'nullable|string|max:255',
        ]);

        $old = null;

        if ($request->hasFile('image')) {
            // age notun chobi save, tarpor-i purono ta muche felo (fail hole purono thake)
            $old = [$gallery->image_path, $gallery->thumb_path];
            $gallery->image_path = ImageStore::store($request->file('image'), 'gallery', 1600, 350);
            $gallery->thumb_path = ImageStore::thumb($gallery->image_path);
        }

        $gallery->title = $request->title;
        $gallery->save();

        foreach ((array) $old as $oldPath) {
            ImageStore::delete($oldPath);   // purono boro chobi + thumbnail duto-i storage theke muche jabe
        }

        return redirect()->back()->with('success', 'Image updated successfully.');
    }

    public function destroy(Gallery $gallery)
    {
        $gallery->delete();                       // age database theke
        ImageStore::delete($gallery->image_path); // tarpor storage theke (boro chobi + thumbnail)
        ImageStore::delete($gallery->thumb_path);

        return redirect()->back()->with('success', 'Image deleted successfully.');
    }
}
