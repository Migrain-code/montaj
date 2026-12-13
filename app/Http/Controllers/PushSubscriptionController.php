<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\WebPush\Base64Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Panel kullanıcısının bu cihazdaki bildirim aboneliği.
 *
 * Herkes yalnız KENDİ aboneliğini kaydeder ve siler; kullanıcı kimliği istekten değil
 * oturumdan alınır. Abonelik adresi yalnız bilinen push servislerinden olabilir.
 */
class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_active, 403);

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:500'],
            'keys.p256dh' => ['required', 'string', 'max:200'],
            'keys.auth' => ['required', 'string', 'max:100'],
            'contentEncoding' => ['nullable', 'string', 'in:aes128gcm'],
        ]);

        if (! PushSubscription::isAllowedEndpoint($data['endpoint'])) {
            throw ValidationException::withMessages(['endpoint' => 'Bu bildirim servisi desteklenmiyor.']);
        }

        $publicKey = Base64Url::decode($data['keys']['p256dh']);

        if (strlen($publicKey) !== 65 || $publicKey[0] !== "\x04" || strlen(Base64Url::decode($data['keys']['auth'])) !== 16) {
            throw ValidationException::withMessages(['keys' => 'Abonelik anahtarları geçersiz.']);
        }

        $user->updatePushSubscription(
            $data['endpoint'],
            $data['keys']['p256dh'],
            $data['keys']['auth'],
            $data['contentEncoding'] ?? 'aes128gcm',
            $request->userAgent(),
        );

        // Çıkış yapılınca bu cihazın aboneliği silinsin diye (AppServiceProvider → Logout).
        $request->session()->put('push_endpoint', $data['endpoint']);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $endpoint = (string) $request->input('endpoint');

        $request->user()->deletePushSubscription($endpoint);

        if ($request->session()->get('push_endpoint') === $endpoint) {
            $request->session()->forget('push_endpoint');
        }

        return response()->json(['ok' => true]);
    }
}
