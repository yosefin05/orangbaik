<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\FonnteMessage;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FonnteMessageController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'direction' => ['nullable', 'in:inbound,outbound'],
            'status' => ['nullable', 'in:unknown,sent,delivered,read,replied,failed'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $query = FonnteMessage::query();
        if (!empty($filters['direction'])) $query->where('direction', $filters['direction']);
        if (!empty($filters['status'])) $query->where('delivery_status', $filters['status']);
        if (!empty($filters['q'])) {
            $term = trim($filters['q']);
            $query->where(function ($builder) use ($term) {
                $builder->where('message_id', 'like', '%' . $term . '%')
                    ->orWhere('target', 'like', '%' . $term . '%')
                    ->orWhere('message', 'like', '%' . $term . '%');
            });
        }

        $messages = $query->orderByDesc('requested_at')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('admin.donasi.whatsapp-history', [
            'messages' => $messages,
            'totalMessages' => FonnteMessage::count(),
            'outboundCount' => FonnteMessage::where('direction', 'outbound')->count(),
            'inboundCount' => FonnteMessage::where('direction', 'inbound')->count(),
            'readCount' => FonnteMessage::where('delivery_status', 'read')->count(),
            'repliedCount' => FonnteMessage::where('delivery_status', 'replied')->count(),
            'filters' => $filters,
        ]);
    }
}
