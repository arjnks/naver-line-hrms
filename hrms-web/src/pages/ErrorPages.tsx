import { ShieldOff } from 'lucide-react';
import { Link } from 'react-router-dom';

export function ForbiddenPage() {
  return (
    <div className="min-h-screen flex items-center justify-center bg-[#F8F8F8] p-6">
      <div className="max-w-md w-full rounded-xl border border-slate-200 bg-white p-8 text-center">
        <div className="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-rose-50 text-rose-600">
          <ShieldOff className="h-6 w-6" />
        </div>
        <h1 className="text-xl font-bold text-[#0C1744]">403 - Access Denied</h1>
        <p className="mt-2 text-sm text-slate-500">
          Your role does not have permission to view this resource. Access is enforced on the backend.
        </p>
        <Link
          to="/"
          className="mt-6 inline-block rounded-lg bg-[#0C1744] px-4 py-2 text-sm font-semibold text-white hover:bg-[#1E2547]"
        >
          Return to Dashboard
        </Link>
      </div>
    </div>
  );
}

export function NotFoundPage() {
  return (
    <div className="min-h-screen flex items-center justify-center bg-[#F8F8F8] p-6">
      <div className="max-w-md w-full rounded-xl border border-slate-200 bg-white p-8 text-center">
        <h1 className="text-xl font-bold text-[#0C1744]">404 - Page Not Found</h1>
        <p className="mt-2 text-sm text-slate-500">The requested page does not exist.</p>
        <Link
          to="/"
          className="mt-6 inline-block rounded-lg bg-[#0C1744] px-4 py-2 text-sm font-semibold text-white hover:bg-[#1E2547]"
        >
          Return to Dashboard
        </Link>
      </div>
    </div>
  );
}
