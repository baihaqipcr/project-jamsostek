<script setup>
import { computed } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    status: {
        type: String,
    },
});

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);
</script>

<template>
    <GuestLayout>
        <Head title="Verifikasi Email" />

        <div class="mb-7">
            <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-slate-900">
                Verifikasi Email
            </h1>
            <p class="mt-2 text-sm leading-6 text-slate-600">
                Buka tautan verifikasi yang dikirim ke email Anda. Jika belum menerimanya, kirim ulang tautan di bawah.
            </p>
        </div>

        <div
            v-if="verificationLinkSent"
            role="status"
            class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-sm text-emerald-800"
        >
            Tautan verifikasi baru telah dikirim ke email Anda.
        </div>

        <form @submit.prevent="submit">
            <div class="flex flex-col-reverse items-stretch justify-between gap-4 sm:flex-row sm:items-center">
                <PrimaryButton
                    type="submit"
                    class="auth-primary-button w-full sm:w-auto"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Mengirim...' : 'Kirim ulang tautan verifikasi' }}
                </PrimaryButton>

                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="min-h-11 text-sm font-medium text-slate-700 underline-offset-4 hover:text-[#066235] hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#087A43] focus-visible:ring-offset-2"
                >
                    Keluar
                </Link>
            </div>
        </form>
    </GuestLayout>
</template>
