import { FormPageHeader } from '@/Components/FormPage';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import { useState } from 'react';
import BidForm from './Partials/BidForm';
import type { BidOptions } from './types';

type CreateProps = {
    options: BidOptions;
    importQuotationUuid?: string | null;
};

export default function Create({ options, importQuotationUuid = null }: CreateProps) {
    const [projectName, setProjectName] = useState('');

    return (
        <AuthenticatedLayout
            stickyTitle={projectName ? `Add bid — ${projectName}` : 'Add bid'}
            header={
                <FormPageHeader
                    section="Work"
                    resource="Bids"
                    resourceHref={route('admin.bids.index')}
                    current="Add new"
                    title="Add new bid"
                />
            }
        >
            <Head title="Add Bid" />

            <div className="py-6 sm:py-8">
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <BidForm
                        action={route('admin.bids.store')}
                        title="Bid information"
                        description="Create a bid with stages, reusable scopes of work, and revising preliminary pricing."
                        options={options}
                        importQuotationUuid={importQuotationUuid}
                        onSelectedProjectNameChange={setProjectName}
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
