import { useMutation, useQuery } from '@tanstack/react-query';
import { LogIn } from 'lucide-react';
import { useEffect } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { api } from '../api';
import { QueryState } from '../ui';
import { InvoiceDocument, type InvoiceDocumentData } from './customer';
import { trackPurchase } from '../track';

/** A pay link path: /pay/ and the invoice's 40-character token. */
export const isPayLinkPath = (path: string) => /^\/pay\/[A-Za-z0-9]{40}$/.test(path);

/** An invoice's pay link, shared by SMS, email, WhatsApp or Messenger: see and pay it without signing in. */
export function PayInvoicePage() {
    const { token } = useParams();
    const [params] = useSearchParams();
    // Anyone can open the link, staff too: only coming back from the gateway is this customer's payment.
    const returned = ['success', 'processing'].includes(params.get('payment') ?? '');
    const query = useQuery({
        queryKey: ['pay-link', token],
        queryFn: async () => (await api.get<InvoiceDocumentData>(`/public/invoices/${token}`)).data,
    });
    const pay = useMutation({
        mutationFn: async (gateway: string) => (await api.post<{ redirect_url: string }>(`/public/invoices/${token}/pay`, { gateway })).data,
        onSuccess: ({ redirect_url }) => window.location.assign(redirect_url),
    });
    useEffect(() => {
        if (returned && query.data) trackPurchase(query.data);
    }, [returned, query.data]);
    const notFound = (query.error as { response?: { status?: number } } | null)?.response?.status === 404;

    return (
        <div className="min-h-screen bg-slate-100 px-3 py-6 sm:px-6 sm:py-10 print:bg-white print:p-0">
            {notFound ? (
                <div className="mx-auto max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
                    <h1 className="text-lg font-semibold text-slate-900">This invoice link is not valid</h1>
                    <p className="mt-2 text-sm text-slate-600">It may have been replaced with a new one. Ask us for a fresh link, or sign in to see your invoices.</p>
                    <Link to="/login" className="ui-btn ui-btn-primary mt-5 inline-flex"><LogIn size={14} /> Sign in</Link>
                </div>
            ) : query.data ? (
                <InvoiceDocument
                    inv={query.data}
                    pay={pay}
                    back={<Link to="/login" className="flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-accent"><LogIn size={14} /> Client area</Link>}
                />
            ) : (
                <QueryState query={query}>{null}</QueryState>
            )}
        </div>
    );
}
