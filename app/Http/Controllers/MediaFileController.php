<?php

namespace App\Http\Controllers;

use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaFileController extends Controller
{
    private const CHUNK_SIZE = 8192;

    /**
     * Stream a file from the private bucket through a stable public URL.
     *
     * Supports HTTP range requests so audio and video can be seeked.
     */
    public function __invoke(Request $request, Media $media): Response
    {
        $stream = Storage::disk($media->disk)->readStream($media->path);

        abort_if($stream === null || $stream === false, Response::HTTP_NOT_FOUND);

        $size = $media->size;
        $start = 0;
        $end = $size - 1;
        $status = Response::HTTP_OK;

        $headers = [
            'Content-Type' => $media->mime_type,
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_INLINE,
                $media->original_name,
                str_replace(['%', '/', '\\'], '_', Str::ascii($media->original_name)),
            ),
        ];

        $rangeHeader = $request->header('Range');

        if ($rangeHeader !== null) {
            $range = $this->parseRange($rangeHeader, $size);

            if ($range === null) {
                fclose($stream);

                return response('', Response::HTTP_REQUESTED_RANGE_NOT_SATISFIABLE, [
                    'Content-Range' => "bytes */{$size}",
                ]);
            }

            [$start, $end] = $range;
            $status = Response::HTTP_PARTIAL_CONTENT;
            $headers['Content-Range'] = "bytes {$start}-{$end}/{$size}";
        }

        $headers['Content-Length'] = $end - $start + 1;

        $response = new StreamedResponse(
            fn () => $this->streamBytes($stream, $start, $end - $start + 1),
            $status,
            $headers,
        );

        $response->setPublic();
        $response->setMaxAge(31536000);
        $response->setImmutable();
        $response->setEtag($media->id);

        if ($status === Response::HTTP_OK && $response->isNotModified($request)) {
            fclose($stream);
        }

        return $response;
    }

    /**
     * Parse a single "bytes=start-end" range into an inclusive [start, end] pair.
     *
     * @return array{0: int, 1: int}|null
     */
    private function parseRange(string $header, int $size): ?array
    {
        if ($size < 1 || ! preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $matches)) {
            return null;
        }

        [, $from, $to] = $matches;

        if ($from === '' && $to === '') {
            return null;
        }

        if ($from === '') {
            $length = (int) $to;

            if ($length < 1) {
                return null;
            }

            return [max(0, $size - $length), $size - 1];
        }

        $start = (int) $from;
        $end = $to === '' ? $size - 1 : min((int) $to, $size - 1);

        if ($start >= $size || $start > $end) {
            return null;
        }

        return [$start, $end];
    }

    /**
     * Echo $length bytes of the stream beginning at $offset.
     *
     * @param  resource  $stream
     */
    private function streamBytes($stream, int $offset, int $length): void
    {
        $this->skipBytes($stream, $offset);

        $remaining = $length;

        while ($remaining > 0 && ! feof($stream)) {
            $chunk = fread($stream, min(self::CHUNK_SIZE, $remaining));

            if ($chunk === false || $chunk === '') {
                break;
            }

            echo $chunk;
            $remaining -= strlen($chunk);
        }

        fclose($stream);
    }

    /**
     * Advance the stream by $bytes, seeking when possible.
     *
     * @param  resource  $stream
     */
    private function skipBytes($stream, int $bytes): void
    {
        if ($bytes < 1) {
            return;
        }

        if (stream_get_meta_data($stream)['seekable'] && fseek($stream, $bytes) === 0) {
            return;
        }

        while ($bytes > 0 && ! feof($stream)) {
            $chunk = fread($stream, min(self::CHUNK_SIZE, $bytes));

            if ($chunk === false || $chunk === '') {
                return;
            }

            $bytes -= strlen($chunk);
        }
    }
}
