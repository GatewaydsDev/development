import { previewHtml } from '@/Pages/Email/mailLayouts';
import { forwardRef, useImperativeHandle, useLayoutEffect, useRef } from 'react';

export type ComposeTemplatePreviewHandle = {
    focus: () => void;
    command: (command: string, value?: string) => string;
    html: () => string;
};

type ComposeTemplatePreviewProps = {
    html: string;
    invalid?: boolean;
    label: string;
    onChange: (html: string) => void;
};

const ComposeTemplatePreview = forwardRef<ComposeTemplatePreviewHandle, ComposeTemplatePreviewProps>(
    function ComposeTemplatePreview({ html, invalid = false, label, onChange }, ref) {
        const surface = useRef<HTMLDivElement>(null);
        const applied = useRef('');

        useLayoutEffect(() => {
            const next = previewHtml(html);

            if (!surface.current || applied.current === next || surface.current.innerHTML === next) {
                applied.current = next;
                return;
            }

            surface.current.innerHTML = next;
            applied.current = next;
        }, [html]);

        const readHtml = () => surface.current?.innerHTML ?? html;

        useImperativeHandle(ref, () => ({
            focus: () => surface.current?.focus(),
            html: readHtml,
            command: (command: string, value?: string) => {
                surface.current?.focus();
                document.execCommand(command, false, value);
                const next = readHtml();
                applied.current = next;
                onChange(next);

                return next;
            },
        }));

        return (
            <div className={`bg-slate-100 px-3 py-3 dark:bg-slate-900 ${invalid ? 'validation-invalid' : ''}`}>
                <div
                    id="mail-body"
                    ref={surface}
                    role="textbox"
                    aria-multiline="true"
                    aria-label={label}
                    contentEditable
                    suppressContentEditableWarning
                    className="mx-auto min-h-96 w-full max-w-[720px] bg-white px-4 py-4 font-[Calibri,Arial,sans-serif] text-sm text-[#111827] shadow-sm outline-none"
                    onInput={(event) => {
                        const next = event.currentTarget.innerHTML;
                        applied.current = next;
                        onChange(next);
                    }}
                    onClick={(event) => {
                        const link = (event.target as HTMLElement).closest('a');

                        if (link) {
                            event.preventDefault();
                        }
                    }}
                />
            </div>
        );
    },
);

export default ComposeTemplatePreview;
