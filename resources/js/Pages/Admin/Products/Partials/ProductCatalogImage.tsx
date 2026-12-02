import type { ProductCatalogImage as ProductCatalogImageData } from '@/lib/productCatalogImage';

export default function ProductCatalogImage({
    image,
}: {
    image: ProductCatalogImageData;
}) {
    return (
        <figure className="ml-auto flex w-36 shrink-0 flex-col items-center gap-1.5 rounded-lg border border-sky-200 bg-white p-2 shadow-sm dark:border-sky-800 dark:bg-sky-950">
            <img
                src={image.src}
                alt={image.alt}
                className="h-24 w-full object-contain"
            />
            <figcaption className="line-clamp-2 text-center text-xs leading-4 text-sky-800 dark:text-sky-200">
                {image.alt}
            </figcaption>
        </figure>
    );
}
