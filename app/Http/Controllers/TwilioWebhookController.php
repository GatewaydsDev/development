<?php

namespace App\Http\Controllers;

use App\Models\SmsSuppression;
use App\Services\UserActivityLogger;
use App\Support\PhoneNumber;
use App\Support\TwilioConfig;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Twilio\Security\RequestValidator;

class TwilioWebhookController extends Controller
{
    public function store(Request $request, UserActivityLogger $activity): Response
    {
        $token = TwilioConfig::token();

        if (! is_string($token) || $token === '' || ! $this->signatureMatches($request, $token)) {
            abort(403);
        }

        $mask = PhoneNumber::mask(PhoneNumber::e164((string) $request->input('From')) ?? (string) $request->input('From'));
        $sid = $this->sid($request);
        $kind = $this->kind($request);

        if ($kind === 'stop') {
            SmsSuppression::suppress((string) $request->input('From'));
            $activity->logSms(null, 'sms opt out', 'Text messages were stopped for '.$mask.'.', [
                'phone_mask' => $mask,
                'message_sid' => $sid,
            ]);
        } elseif ($kind === 'start') {
            SmsSuppression::resume((string) $request->input('From'));
            $activity->logSms(null, 'sms opt in', 'Text messages were resumed for '.$mask.'.', [
                'phone_mask' => $mask,
                'message_sid' => $sid,
            ]);
        } elseif ($kind === 'help') {
            $activity->logSms(null, 'sms help', 'Help was requested for '.$mask.'.', [
                'phone_mask' => $mask,
                'message_sid' => $sid,
            ]);
        } else {
            $status = strtolower(trim((string) $request->input('MessageStatus', 'received')));
            $errorCode = trim((string) $request->input('ErrorCode', ''));
            $activity->logSms(null, 'sms status', 'A text message is '.$status.'.', [
                'phone_mask' => $mask,
                'message_sid' => $sid,
                'message_status' => $status,
                'status' => $status,
                'error_code' => $errorCode,
            ]);
        }

        return response('', 204);
    }

    private function signatureMatches(Request $request, string $token): bool
    {
        $signature = $request->header('X-Twilio-Signature');

        if (! is_string($signature) || $signature === '') {
            return false;
        }

        $params = $request->post();

        return (new RequestValidator($token))->validate(
            $signature,
            $request->fullUrl(),
            is_array($params) ? $params : [],
        );
    }

    private function kind(Request $request): string
    {
        $optOut = strtoupper(trim((string) $request->input('OptOutType')));

        if (in_array($optOut, ['STOP', 'START', 'HELP'], true)) {
            return strtolower($optOut);
        }

        $body = strtolower(trim((string) $request->input('Body')));

        if (in_array($body, ['stop', 'stopall', 'unsubscribe', 'cancel', 'end', 'quit'], true)) {
            return 'stop';
        }

        if (in_array($body, ['start', 'unstop', 'yes'], true)) {
            return 'start';
        }

        if (in_array($body, ['help', 'info'], true)) {
            return 'help';
        }

        return 'status';
    }

    private function sid(Request $request): string
    {
        $sid = trim((string) $request->input('MessageSid', $request->input('SmsSid')));

        return preg_match('/^SM[0-9a-f]{32}$/i', $sid) === 1 ? $sid : '';
    }
}
