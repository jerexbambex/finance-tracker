import { Head, useForm } from '@inertiajs/react';
import { AlertTriangle, Download, Upload } from 'lucide-react';
import React from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout, { SettingsRow } from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
  {
    title: 'Data Management',
    href: '/settings/data-management',
  },
];

export default function DataManagement() {
  const { data, setData, post, processing } = useForm({
    file: null as File | null,
  });

  const handleImport = (e: React.FormEvent) => {
    e.preventDefault();
    if (data.file) {
      post('/settings/data-management/import');
    }
  };

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Data Management" />

      <SettingsLayout>
        <SettingsRow
          title="Full backup"
          description="Every account, category, transaction, budget, goal, recurring schedule, reminder and tag, as one JSON file."
        >
          <Button asChild variant="outline" className="h-9 gap-1.5 rounded-[10px] px-4">
            <a href="/export/all-data" download>
              <Download className="h-4 w-4" />
              Download backup (.json)
            </a>
          </Button>
        </SettingsRow>

        <SettingsRow
          title="Restore from backup"
          description="Brings back everything in a Penniepal JSON backup."
        >
          <form onSubmit={handleImport} className="space-y-3">
            <Label htmlFor="file" className="sr-only">Backup file</Label>
            <Input
              id="file"
              type="file"
              accept=".json"
              onChange={(e) => setData('file', e.target.files?.[0] || null)}
              className="h-10 cursor-pointer rounded-[10px] pt-1.5 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-muted file:px-2.5 file:py-1 file:text-xs file:font-medium"
            />

            <div className="flex gap-2 rounded-[10px] bg-amber-500/10 p-3 text-xs text-amber-900 dark:text-amber-200">
              <AlertTriangle className="h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400" />
              <span>
                Restoring adds what's in the backup to your workspace. Records already here are skipped, so restoring the same file twice won't duplicate anything. Receipt attachments aren't included in backups.
              </span>
            </div>

            <Button type="submit" disabled={!data.file || processing} className="h-9 gap-1.5 rounded-[10px] px-4">
              <Upload className="h-4 w-4" />
              {processing ? 'Restoring…' : 'Restore backup'}
            </Button>
          </form>
        </SettingsRow>
      </SettingsLayout>
    </AppLayout>
  );
}
