import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { Navbar } from '@/components/navbar';
import { LeftSidebar } from '@/components/LeftSidebar';
import { PostCard } from '@/components/PostCard';
import type { SharedData, BreadcrumbItem } from '@/types';
import type { FeedPost } from '@/types/post';

interface PostDetailProps {
  post: FeedPost;
}

const breadcrumbs: BreadcrumbItem[] = [];

export default function PostDetailPage({ post: initialPost }: PostDetailProps) {
  const { auth } = usePage<SharedData>().props;
  const currentUser = auth.user;
  const [post, setPost] = useState<FeedPost>(initialPost);

  const handleLikeToggle = (_postId: number, liked: boolean, count: number) => {
    setPost(prev => ({ ...prev, is_liked: liked, likes_count: count }));
  };

  const handleBookmarkToggle = (_postId: number, bm: boolean) => {
    setPost(prev => ({ ...prev, is_bookmarked: bm }));
  };

  const handleDelete = () => {
    router.visit('/dashboard');
  };

  const handlePostUpdated = (updated: FeedPost) => {
    setPost(updated);
  };

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Prediction Detail" />
      <div className="flex min-h-screen w-full flex-col bg-zinc-50 dark:bg-zinc-950">
        <Navbar />
        <LeftSidebar viewMode="mobile" />

        <div className="flex justify-center px-4 pt-2 pb-20 md:pb-8">
          <div className="grid w-full max-w-[1440px] grid-cols-1 items-start gap-6 lg:grid-cols-4">
            <div className="hidden lg:sticky lg:top-[80px] lg:col-span-1 lg:block">
              <LeftSidebar viewMode="desktop" />
            </div>

            <div className="col-span-1 w-full space-y-4 lg:col-span-2">
              <div className="flex items-center justify-between">
                <Link
                  href="/dashboard"
                  className="inline-flex items-center gap-1.5 text-xs font-bold text-zinc-600 dark:text-zinc-300 hover:text-[#b46d23] transition-colors no-underline"
                >
                  <ArrowLeft className="w-4 h-4" />
                  Back to Dashboard
                </Link>
              </div>

              <PostCard
                post={post}
                currentUser={currentUser}
                onLikeToggle={handleLikeToggle}
                onBookmarkToggle={handleBookmarkToggle}
                onDelete={handleDelete}
                onPostUpdated={handlePostUpdated}
                showAuthor={true}
              />
            </div>

            <div className="hidden lg:col-span-1 lg:block" />
          </div>
        </div>
      </div>
    </AppLayout>
  );
}

