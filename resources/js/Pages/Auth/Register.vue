<script setup>
import AuthPasswordField from '@/Components/AuthPasswordField.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Daftar Akun Petugas" />

        <div class="mb-6">
            <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-slate-900">
                Daftar Akun Petugas
            </h1>
            <p class="mt-2 text-sm leading-6 text-slate-600">
                Buat akun untuk mengakses ruang kerja Bidang KSI.
            </p>
        </div>

        <form class="space-y-4" novalidate @submit.prevent="submit">
            <div>
                <InputLabel for="name" value="Nama Lengkap" class="auth-label" />
                <TextInput
                    id="name"
                    type="text"
                    class="auth-input mt-1 block w-full"
                    v-model="form.name"
                    required
                    autocomplete="name"
                    :aria-invalid="Boolean(form.errors.name)"
                    :aria-describedby="form.errors.name ? 'name-error' : undefined"
                />
                <InputError id="name-error" role="alert" class="mt-1.5" :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" value="Email" class="auth-label" />
                <TextInput
                    id="email"
                    type="email"
                    class="auth-input mt-1 block w-full"
                    v-model="form.email"
                    required
                    autocomplete="username"
                    :aria-invalid="Boolean(form.errors.email)"
                    :aria-describedby="form.errors.email ? 'email-error' : undefined"
                />
                <InputError id="email-error" role="alert" class="mt-1.5" :message="form.errors.email" />
            </div>

            <AuthPasswordField
                id="password"
                v-model="form.password"
                label="Kata sandi"
                autocomplete="new-password"
                :error="form.errors.password"
            />

            <AuthPasswordField
                id="password_confirmation"
                v-model="form.password_confirmation"
                label="Konfirmasi kata sandi"
                autocomplete="new-password"
                :error="form.errors.password_confirmation"
            />

            <div class="flex flex-col-reverse items-stretch justify-between gap-4 pt-2 sm:flex-row sm:items-center">
                <Link
                    :href="route('login')"
                    class="text-center text-sm font-medium text-[#087A43] underline-offset-4 hover:text-[#066235] hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#087A43] focus-visible:ring-offset-2 sm:text-left"
                >
                    Sudah punya akun? Masuk
                </Link>
                <PrimaryButton
                    type="submit"
                    class="auth-primary-button w-full sm:w-auto"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Memproses...' : 'Daftar akun' }}
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
