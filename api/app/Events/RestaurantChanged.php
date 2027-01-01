<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Hanya berisi jenis data yang berubah, bukan datanya. Setiap layar mengambil ulang datanya lewat API
 * yang memeriksa hak akses, jadi saluran publik ini tidak pernah membocorkan isi pesanan atau nama tamu.
 *
 * Dikirim setelah transaksi selesai. Bila server WebSocket mati, permintaan pengguna tetap berhasil (ShouldRescue).
 */
class RestaurantChanged implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;

    /** @param array<int, string> $topics */
    public function __construct(public readonly array $topics) {}

    public function broadcastOn(): Channel
    {
        return new Channel('restaurant');
    }

    public function broadcastAs(): string
    {
        return 'changed';
    }
}
