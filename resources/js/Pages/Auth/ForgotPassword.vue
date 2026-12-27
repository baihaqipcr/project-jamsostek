<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <GuestLayout>
        <Head title="Atur Ulang Kata Sandi" />

        <div class="mb-7">
            <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-slate-900">
                Atur Ulang Kata Sandi
            </h1>
            <p class="mt-2 text-sm leading-6 text-slate-600">
                Masukkan email akun Anda. Kami akan mengirimkan tautan untuk membuat kata sandi baru.
            </p>
        </div>

        <div
            v-if="status"
            role="status"
            class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-sm text-emerald-800"
        >
            {{ status }}
        </div>

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <div>
                <InputLabel for="email" value="Email" class="auth-label" />
                <TextInput
                    id="email"
                    type="email"
                    class="auth-input mt-1 block w-full"
                    v-model="form.email"
                    required
                    autofocus
                    autocomplete="username"
                    :aria-invalid="Boolean(form.errors.email)"
                    :aria-describedby="form.errors.email ? 'email-error' : undefined"
                />
                <InputError id="email-error" role="alert" class="mt-1.5" :message="form.errors.email" />
            </div>

            <PrimaryButton
                type="submit"
                class="auth-primary-button w-full"
                :disabled="form.processing"
            >
                {{ form.processing ? 'Mengirim...' : 'Kirim tautan pemulihan' }}
            </PrimaryButton>
        </form>

        <div class="mt-6 text-center">
            <Link
                :href="route('login')"
                class="text-sm font-medium text-[#087A43] underline-offset-4 hover:text-[#066235] hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#087A43] focus-visible:ring-offset-2"
            >
                Kembali ke halaman masuk
            </Link>
        </div>
    </GuestLayout>
</template>
