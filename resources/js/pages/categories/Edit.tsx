import { Head, useForm, Link } from '@inertiajs/react';
import { Folder } from 'lucide-react';
import React from 'react';

import { CategoryIconPicker } from '@/components/category-icon-picker';
import { FormFooter, FormShell } from '@/components/form-shell';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';

interface Category {
  id: string;
  name: string;
  type: string;
  color: string;
  icon?: string | null;
}

interface Props {
  category: Category;
}

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'Categories', href: '/categories' },
  { title: 'Edit Category', href: '#' },
];

export default function Edit({ category }: Props) {
  const { data, setData, put, processing, errors } = useForm({
    name: category.name,
    type: category.type,
    color: category.color || '#6366f1',
    icon: category.icon ?? '',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    put(`/categories/${category.id}`);
  };

  const colorOptions = [
    { value: '#ef4444', label: 'Red' },
    { value: '#f97316', label: 'Orange' },
    { value: '#f59e0b', label: 'Amber' },
    { value: '#eab308', label: 'Yellow' },
    { value: '#84cc16', label: 'Lime' },
    { value: '#22c55e', label: 'Green' },
    { value: '#10b981', label: 'Emerald' },
    { value: '#14b8a6', label: 'Teal' },
    { value: '#06b6d4', label: 'Cyan' },
    { value: '#0ea5e9', label: 'Sky' },
    { value: '#3b82f6', label: 'Blue' },
    { value: '#6366f1', label: 'Indigo' },
    { value: '#8b5cf6', label: 'Violet' },
    { value: '#a855f7', label: 'Purple' },
    { value: '#d946ef', label: 'Fuchsia' },
    { value: '#ec4899', label: 'Pink' },
    { value: '#f43f5e', label: 'Rose' },
    { value: '#6b7280', label: 'Slate' },
  ];

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Edit Category" />

      <FormShell icon={Folder} title="Edit Category" description="Update category name, type classification, or badge color." backHref="/categories" backLabel="Back to Categories">
          <form onSubmit={handleSubmit} className="space-y-6">
            <div>
              <Label htmlFor="name" className="text-xs font-medium text-muted-foreground">
                Category Name
              </Label>
              <Input
                id="name"
                value={data.name}
                onChange={(e) => setData('name', e.target.value)}
                className={`mt-1.5 h-10 rounded-xl text-xs bg-background/80 ${errors.name ? 'border-destructive' : 'border-border/70'}`}
              />
              {errors.name && <p className="text-destructive text-xs mt-1">{errors.name}</p>}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <Label htmlFor="type" className="text-xs font-medium text-muted-foreground">
                  Type
                </Label>
                <Select value={data.type} onValueChange={(value) => setData('type', value)}>
                  <SelectTrigger className="mt-1.5 h-10 rounded-xl text-xs bg-background/80 border-border/70">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="expense" className="text-xs">Expense</SelectItem>
                    <SelectItem value="income" className="text-xs">Income</SelectItem>
                  </SelectContent>
                </Select>
              </div>

              <div>
                <Label htmlFor="color" className="text-xs font-medium text-muted-foreground">
                  Badge Color
                </Label>
                <div className="flex gap-2 items-center mt-1.5">
                  <Select value={data.color} onValueChange={(value) => setData('color', value)}>
                    <SelectTrigger className="h-10 rounded-xl text-xs bg-background/80 border-border/70">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {colorOptions.map((option) => (
                        <SelectItem key={option.value} value={option.value} className="text-xs">
                          <div className="flex items-center gap-2">
                            <div
                              className="w-3.5 h-3.5 rounded-full ring-1 ring-border/50"
                              style={{ backgroundColor: option.value }}
                            />
                            {option.label}
                          </div>
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <div
                    className="w-10 h-10 rounded-xl border border-border/70 shadow-xs shrink-0"
                    style={{ backgroundColor: data.color }}
                  />
                </div>
              </div>
            </div>

            <div>
              <Label id="icon-label" className="text-xs font-medium text-muted-foreground">
                Icon <span className="font-normal">(optional)</span>
              </Label>
              <CategoryIconPicker
                labelId="icon-label"
                value={data.icon}
                color={data.color}
                onChange={(value) => setData('icon', value)}
                invalid={!!errors.icon}
              />
              {errors.icon && <p className="text-destructive text-xs mt-1">{errors.icon}</p>}
            </div>

            <FormFooter>
              <Button type="submit" disabled={processing} className="rounded-xl px-5 text-xs font-semibold shadow-xs">
                {processing ? 'Saving...' : 'Update Category'}
              </Button>
              <Button type="button" variant="outline" asChild className="rounded-xl px-4 text-xs border-border/70">
                <Link href="/categories">Cancel</Link>
              </Button>
            </FormFooter>
          </form>
        </FormShell>
    </AppLayout>
  );
}
