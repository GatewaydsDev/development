import type { ProductCatalogImage as ProductCatalogImageData } from '@/lib/productCatalogImage';
import { ImagePlusIcon } from 'lucide-react';
import { useRef } from 'react';

export default function ProductCatalogImage({
    image,
    label,
    hasPhoto,
    uploading,
    onFile,
}: {
    image: ProductCatalogImageData | null;
    label: string;
    hasPhoto: boolean;
    uploading: boolean;
    onFile: (file: File) => void;
}) {
    const inputRef = useRef<HTMLInputElement>(null);

    return (
        <figure className="ml-auto flex w-full max-w-80 shrink-0 flex-col items-center gap-2 self-start rounded-xl border border-sky-300 bg-white p-3 shadow-md dark:border-sky-700 dark:bg-slate-950 lg:w-80">
            {image ? (
                <img
                    src={image.src}
                    alt={image.alt}
                    className="h-64 w-full rounded-lg bg-white object-contain"
                />
            ) : (
                <div className="flex h-64 w-full items-center justify-center rounded-lg border border-dashed border-sky-300 bg-sky-50 text-sky-700 dark:border-sky-700 dark:bg-sky-950 dark:text-sky-200">
                    <ImagePlusIcon className="size-8" />
                </div>
            )}
            <figcaption className="line-clamp-2 text-center text-xs leading-4 text-sky-800 dark:text-sky-200">
                {label}
            </figcaption>
            <button
                type="button"
                disabled={uploading}
                onClick={() => inputRef.current?.click()}
                className="inline-flex h-7 items-center rounded-md bg-sky-700 px-2.5 text-xs font-medium text-white hover:bg-sky-800 disabled:opacity-60"
            >
                {uploading ? 'Adding…' : hasPhoto ? 'Change image' : 'Add image'}
            </button>
            <input
                ref={inputRef}
                type="file"
                accept="image/jpeg,image/png,image/webp,image/gif"
                className="sr-only"
                aria-label={hasPhoto ? 'Change image' : 'Add image'}
                onChange={(event) => {
                    const file = event.target.files?.[0];
                    event.target.value = '';

                    if (file) {
                        onFile(file);
                    }
                }}
            />
        </figure>
    );
}
