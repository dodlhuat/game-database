<?php

namespace App\Http\Controllers;

use App\Http\Requests\DonationRequest;
use App\Mail\DonationMail;
use App\Models\User;
use App\Services\ImageUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Mail;

class DonationController extends Controller
{
    public function __construct(private ImageUploadService $imageUpload) {}

    public function store(DonationRequest $request): JsonResponse
    {
        $donor = $request->donor();
        $name = $donor ? $donor->name : $request->string('name')->trim()->toString();
        $email = $donor ? $donor->email : $request->string('email')->trim()->toString();

        // compressForAttachment() already base64-encodes its returned contents:
        // queue payloads are JSON-encoded, so raw binary must survive serialization
        // (see DonationMail::attachments()).
        $images = collect($request->file('images', []))
            ->map(fn ($file) => $this->imageUpload->compressForAttachment($file))
            ->all();

        /** @var list<string> $games validated as games.* string by DonationRequest */
        $games = $request->validated('games');

        $adminEmails = User::where('role', 'ADMIN')->pluck('email');

        if ($adminEmails->isNotEmpty()) {
            Mail::to($adminEmails->all())->queue(
                new DonationMail($name, $email, $games, $images, isMember: $donor !== null)
            );
        }

        return response()->json([
            'message' => 'Danke, du Legende! Wir melden uns bei dir, um die Übergabe zu organisieren.',
        ], 201);
    }
}
