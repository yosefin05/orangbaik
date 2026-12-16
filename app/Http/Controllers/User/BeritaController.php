<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Berita;

class BeritaController extends Controller
{
    public function index()
    {
        $beritas = Berita::with(['user'])
            ->where('status', 'published')
            ->latest()
            ->paginate(12);

        $myDrafts = auth()->check()
            ? Berita::where('user_id', auth()->id())->where('status', 'draft')->latest()->get()
            : collect();

        return view('pages.berita', compact('beritas', 'myDrafts'));
    }
    public function show($slug)
    {
        $berita = Berita::with([
            'user',
            'komentar.user'
        ])->where(function ($query) use ($slug) {
            $query->where('slug', $slug)
                ->orWhere('custom_slug', $slug);
        })
            ->where('status', 'published')
            ->firstOrFail();

        $relatedNews = Berita::where('status', 'published')
            ->where('id', '!=', $berita->id)
            ->latest()
            ->take(8)
            ->get();

        return view('pages.detail-berita', compact(
            'berita',
            'relatedNews'
        ));
    }
}
