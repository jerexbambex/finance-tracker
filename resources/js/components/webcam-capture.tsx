import { Camera, Loader2, RefreshCw, VideoOff } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Status = 'starting' | 'live' | 'error';

/**
 * Whether "Take photo" should open the in-page camera: on computers, where
 * the browser ignores `capture` and only shows a file picker. Phones and
 * tablets keep their own camera app, which focuses better and has a flash.
 */
export function prefersWebcam(): boolean {
    if (typeof window === 'undefined' || !navigator.mediaDevices?.getUserMedia)
        return false;
    return !window.matchMedia('(pointer: coarse)').matches;
}

function cameraError(error: unknown): string {
    const name = error instanceof DOMException ? error.name : '';
    if (name === 'NotAllowedError' || name === 'SecurityError') {
        return 'Camera access is blocked. Allow the camera for this site (the icon in the address bar), or use Upload.';
    }
    if (name === 'NotFoundError' || name === 'OverconstrainedError') {
        return 'No camera was found on this computer. Use Upload instead.';
    }
    if (name === 'NotReadableError') {
        return 'The camera is in use by another app. Close it and try again, or use Upload.';
    }
    return 'The camera could not be started. Use Upload instead.';
}

/**
 * The computer's webcam in a dialog: a live preview, then "Capture" hands a
 * JPEG of the frame to onCapture. The camera is switched off as soon as the
 * dialog closes. The preview isn't mirrored, so the receipt's text reads
 * the right way round.
 */
export function WebcamCapture({
    open,
    onOpenChange,
    onCapture,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCapture: (file: File) => void;
}) {
    const video = useRef<HTMLVideoElement>(null);
    const stream = useRef<MediaStream | null>(null);
    const [status, setStatus] = useState<Status>('starting');
    const [error, setError] = useState('');
    const [cameras, setCameras] = useState<MediaDeviceInfo[]>([]);
    const [cameraIndex, setCameraIndex] = useState(0);

    const stop = useCallback(() => {
        stream.current?.getTracks().forEach((track) => track.stop());
        stream.current = null;
    }, []);

    useEffect(() => {
        if (!open) {
            stop();
            return;
        }

        let cancelled = false;

        const start = async () => {
            try {
                const deviceId = cameras[cameraIndex]?.deviceId;
                const media = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: {
                        ...(deviceId
                            ? { deviceId: { exact: deviceId } }
                            : { facingMode: { ideal: 'environment' } }),
                        width: { ideal: 1920 },
                        height: { ideal: 1080 },
                    },
                });
                if (cancelled) {
                    media.getTracks().forEach((track) => track.stop());
                    return;
                }
                stop();
                stream.current = media;
                if (video.current) {
                    video.current.srcObject = media;
                    await video.current.play().catch(() => undefined);
                }
                setStatus('live');

                // Device labels are only readable once the camera is allowed.
                const devices = await navigator.mediaDevices.enumerateDevices();
                if (!cancelled)
                    setCameras(devices.filter((d) => d.kind === 'videoinput'));
            } catch (e) {
                if (cancelled) return;
                setError(cameraError(e));
                setStatus('error');
            }
        };
        void start();

        return () => {
            cancelled = true;
        };
        // cameras is read only to pick the device; re-running when the list loads would restart the camera.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, cameraIndex, stop]);

    // Never leave the camera light on after the form goes away.
    useEffect(() => stop, [stop]);

    // Back to "starting" on close and on a camera switch, so a reopened
    // dialog never offers Capture before the new stream is live.
    const setOpen = (next: boolean) => {
        if (!next) setStatus('starting');
        onOpenChange(next);
    };

    const switchCamera = () => {
        setStatus('starting');
        setCameraIndex((i) => (i + 1) % cameras.length);
    };

    const capture = () => {
        const el = video.current;
        if (!el || !el.videoWidth) return;

        const canvas = document.createElement('canvas');
        canvas.width = el.videoWidth;
        canvas.height = el.videoHeight;
        canvas.getContext('2d')?.drawImage(el, 0, 0);
        canvas.toBlob(
            (blob) => {
                if (!blob) return;
                onCapture(
                    new File([blob], `receipt-${Date.now()}.jpg`, {
                        type: 'image/jpeg',
                    }),
                );
                setOpen(false);
            },
            'image/jpeg',
            0.9,
        );
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Take a photo of the receipt</DialogTitle>
                    <DialogDescription>
                        Hold the whole receipt flat in front of the camera, in
                        good light.
                    </DialogDescription>
                </DialogHeader>

                <div className="relative aspect-video overflow-hidden rounded-xl bg-black">
                    <video
                        ref={video}
                        autoPlay
                        playsInline
                        muted
                        className="h-full w-full object-contain"
                    />
                    {status === 'starting' && (
                        <div className="absolute inset-0 flex items-center justify-center gap-2 text-sm text-white/80">
                            <Loader2 className="h-4 w-4 animate-spin" />
                            Starting camera…
                        </div>
                    )}
                    {status === 'error' && (
                        <div className="absolute inset-0 flex flex-col items-center justify-center gap-2 p-6 text-center text-sm text-white/90">
                            <VideoOff className="h-6 w-6" />
                            {error}
                        </div>
                    )}
                </div>

                <div className="flex items-center justify-between gap-2">
                    {cameras.length > 1 ? (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={switchCamera}
                        >
                            <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                            Switch camera
                        </Button>
                    ) : (
                        <span />
                    )}
                    <div className="flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            onClick={capture}
                            disabled={status !== 'live'}
                        >
                            <Camera className="mr-1.5 h-4 w-4" />
                            Capture
                        </Button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}
