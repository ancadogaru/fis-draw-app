<?php

namespace App\Http\Requests;

use App\Domain\Access\UserCanDraw;
use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * A draw made in the offline app: its .fisdraw.json export, uploaded as a file or sent as the
 * JSON body, and optionally a scan of the signed protocol.
 */
class ImportOfflineDrawRequest extends FormRequest
{
    /** The largest .fisdraw.json accepted, in KB: far above a full start list with its event log. */
    public const EXPORT_MAX_KB = 2048;

    /** Resolved from the container before validation, so a viewer gets 403, not 422. */
    public function authorize(UserCanDraw $userCanDraw): bool
    {
        $userCanDraw();

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'export' => ['sometimes', 'file', 'extensions:json', 'mimetypes:application/json,text/plain', 'max:'.self::EXPORT_MAX_KB],
            'protocol' => StoreManualDrawRequest::PROTOCOL_RULES,
        ];
    }

    /**
     * The offline app's export, from the uploaded file or else the JSON body, without the override reason.
     *
     * @return array<string, mixed>
     */
    public function export(): array
    {
        $export = $this->hasFile('export')
            ? json_decode($this->file('export')->get(), true)
            : $this->json()->all();

        abort_unless(is_array($export), Response::HTTP_UNPROCESSABLE_ENTITY, 'The export file is not valid JSON.');

        unset($export['supersede_reason']);

        return $export;
    }

    /** Only to replace the competition's official online draw, confirmed or not; the import service checks it is an admin. */
    public function supersedeReason(): ?string
    {
        $reason = $this->query('supersede_reason') ?? $this->input('supersede_reason');
        if ($reason === null) {
            return null;
        }

        $minLength = SupersedeDrawRequest::MIN_REASON_LENGTH;
        abort_if(mb_strlen(trim((string) $reason)) < $minLength, Response::HTTP_UNPROCESSABLE_ENTITY,
            "supersede_reason needs at least {$minLength} characters.");

        return (string) $reason;
    }
}
