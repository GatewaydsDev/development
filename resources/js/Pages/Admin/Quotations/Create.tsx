import { FormPageHeader } from '@/Components/FormPage';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import QuotationForm from './Partials/QuotationForm';
import type { QuotationOptions } from './types';

type CreateProps = {
    options: QuotationOptions;
};

export default function Create({ options }: CreateProps) {
    return (
        <AuthenticatedLayout
            fullWidth
            header={
                <FormPageHeader
                    section="Work"
                    resource="Quotations"
                    resourceHref={route('admin.quotations.index')}
                    current="Add new"
                    title="Add new quotation"
                />
            }
        >
            <Head title="Add Quotation" />

            <div className="w-full px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
                <div className="w-full">
                    <QuotationForm
                        action={route('admin.quotations.store')}
                        title="Quotation information"
                        description="Choose the project, then select a contractor or the owner of the project. Pick which contacts appear on the quotation."
                        options={options}
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
