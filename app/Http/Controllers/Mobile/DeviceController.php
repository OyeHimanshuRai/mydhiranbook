<?php
namespace App\Http\Controllers\Mobile;

use App\Models\MobileDeviceSession;
use App\Support\MobileApi;
use Illuminate\Http\Request;

/** The signed-in phone's Expo push token. Only ever the current device session's own row (from the token, never from the request). */
class DeviceController
{
    public function storePushToken(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255', 'regex:/^Expo(nent)?PushToken\[[A-Za-z0-9_-]{10,}\]$/']]);
        $session = $request->attributes->get('mobile_session');
        // A phone handed to another person must not keep notifying the first one: a token belongs to one session only.
        MobileDeviceSession::where('push_token', $data['token'])->whereKeyNot($session->id)->update(['push_token' => null]);
        $session->forceFill(['push_token' => $data['token']])->save();

        return MobileApi::ok(['registered' => true]);
    }

    public function clearPushToken(Request $request)
    {
        $request->attributes->get('mobile_session')->forceFill(['push_token' => null])->save();

        return MobileApi::ok(['registered' => false]);
    }
}
