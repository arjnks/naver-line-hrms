import { ArrowLeft, ShieldOff, SearchX } from 'lucide-react';
import { Link } from 'react-router-dom';
import { Card } from '../components/ui';

export function ForbiddenPage() {
  return (
    <div className="min-h-svh flex items-center justify-center bg-[var(--color-background)] p-6">
      <Card className="max-w-md w-full p-8 text-center shadow-navy-tint">
        <div className="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-[var(--color-status-danger-bg)] text-[var(--color-status-danger)]">
          <ShieldOff className="h-6 w-6" aria-hidden="true" />
        </div>
        <h1 className="text-xl font-bold text-[var(--color-text-primary)]">403 - Access Denied</h1>
        <p className="mt-2 text-sm text-[var(--color-text-secondary)]">
          Your role does not have permission to view this resource. Access is enforced on the server.
        </p>
        <Link
          to="/"
          className="mt-6 inline-flex h-9 items-center gap-2 rounded-[var(--radius-control)] bg-[var(--color-action-primary)] px-4 text-sm font-semibold text-white hover:bg-[var(--color-action-primary-hover)]"
        >
          <ArrowLeft className="h-4 w-4" aria-hidden="true" />
          Return to Dashboard
        </Link>
      </Card>
    </div>
  );
}

export function NotFoundPage() {
  return (
    <div className="min-h-svh flex items-center justify-center bg-[var(--color-background)] p-6">
      <Card className="max-w-md w-full p-8 text-center shadow-navy-tint">
        <div className="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-[var(--color-surface-subtle)] text-[var(--color-text-primary)]">
          <SearchX className="h-6 w-6" aria-hidden="true" />
        </div>
        <h1 className="text-xl font-bold text-[var(--color-text-primary)]">404 - Page Not Found</h1>
        <p className="mt-2 text-sm text-[var(--color-text-secondary)]">
          The page you requested does not exist or has moved.
        </p>
        <Link
          to="/"
          className="mt-6 inline-flex h-9 items-center gap-2 rounded-[var(--radius-control)] bg-[var(--color-action-primary)] px-4 text-sm font-semibold text-white hover:bg-[var(--color-action-primary-hover)]"
        >
          <ArrowLeft className="h-4 w-4" aria-hidden="true" />
          Return to Dashboard
        </Link>
      </Card>
    </div>
  );
}
