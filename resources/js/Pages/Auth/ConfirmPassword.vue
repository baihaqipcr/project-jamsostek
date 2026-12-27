<script setup>
import AuthPasswordField from '@/Components/AuthPasswordField.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onFinish: () => form.reset(),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Konfirmasi Kata Sandi" />

        <div class="mb-7">
            <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-slate-900">
                Konfirmasi Kata Sandi
            </h1>
            <p class="mt-2 text-sm leading-6 text-slate-600">
                Masukkan kata sandi Anda untuk melanjutkan.
            </p>
        </div>

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <AuthPasswordField
                id="password"
                v-model="form.password"
                label="Kata sandi"
                autocomplete="current-password"
                autofocus
                :error="form.errors.password"
            />
            <PrimaryButton
                type="submit"
                class="auth-primary-button w-full"
                :disabled="form.processing"
            >
                {{ form.processing ? 'Memproses...' : 'Konfirmasi' }}
            </PrimaryButton>
        </form>
    </GuestLayout>
</template>
