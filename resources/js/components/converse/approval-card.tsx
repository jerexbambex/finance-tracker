import {
    type ApprovalDecision,
    type PendingApproval,
} from '@laravel/converse-react';
import { Fragment } from 'react';

type ApprovalCardProps = {
    approval: PendingApproval;
    decision?: ApprovalDecision;
    disabled: boolean;
    onApprove: () => void;
    onReject: () => void;
};

function display(value: unknown): string {
    return typeof value === 'string' ? value : JSON.stringify(value);
}

export function ApprovalCard({
    approval,
    decision,
    disabled,
    onApprove,
    onReject,
}: ApprovalCardProps) {
    // Our tools describe the change in plain words (the reason); the raw
    // arguments (internal ids) are only shown when a tool gives none.
    const entries = approval.reason ? [] : Object.entries(approval.arguments);

    return (
        <div className="space-y-3">
            <div className="space-y-1">
                <p className="font-medium text-foreground">
                    Approve this change?
                </p>
                {approval.reason && (
                    <p className="text-foreground">
                        {approval.reason}
                    </p>
                )}
            </div>

            {entries.length > 0 && (
                <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 font-mono text-xs">
                    {entries.map(([name, value]) => (
                        <Fragment key={name}>
                            <dt className="text-muted-foreground">{name}</dt>
                            <dd className="break-all text-foreground">
                                {display(value)}
                            </dd>
                        </Fragment>
                    ))}
                </dl>
            )}

            {decision ? (
                <p className="text-xs text-muted-foreground">
                    {decision.action === 'approve' ? 'Approved' : 'Rejected'}.
                    Waiting for the other answers.
                </p>
            ) : (
                <div className="flex gap-2">
                    <button
                        type="button"
                        className="inline-flex h-8 items-center rounded-md bg-primary px-3 text-xs font-medium text-primary-foreground outline-none hover:bg-primary/90 focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:pointer-events-none disabled:opacity-50"
                        disabled={disabled}
                        onClick={onApprove}
                    >
                        Approve
                    </button>
                    <button
                        type="button"
                        className="inline-flex h-8 items-center rounded-md border border-border bg-card px-3 text-xs font-medium text-foreground outline-none hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:pointer-events-none disabled:opacity-50 dark:bg-transparent"
                        disabled={disabled}
                        onClick={onReject}
                    >
                        Reject
                    </button>
                </div>
            )}
        </div>
    );
}
