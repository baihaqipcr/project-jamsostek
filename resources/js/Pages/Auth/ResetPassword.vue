<script setup>
import AuthPasswordField from '@/Components/AuthPasswordField.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
    email: {
        type: String,
        required: true,
    },
    token: {
        type: String,
        required: true,
    },
});

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Buat Kata Sandi Baru" />

        <div class="mb-6">
            <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-slate-900">
                Buat Kata Sandi Baru
            </h1>
            <p class="mt-2 text-sm leading-6 text-slate-600">
                Masukkan email akun dan kata sandi baru.
            </p>
        </div>

        <form class="space-y-4" novalidate @submit.prevent="submit">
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

            <AuthPasswordField
                id="password"
                v-model="form.password"
                label="Kata sandi baru"
                autocomplete="new-password"
                :error="form.errors.password"
            />
            <AuthPasswordField
                id="password_confirmation"
                v-model="form.password_confirmation"
                label="Konfirmasi kata sandi baru"
                autocomplete="new-password"
                :error="form.errors.password_confirmation"
            />

            <PrimaryButton
                type="submit"
                class="auth-primary-button w-full"
                :disabled="form.processing"
            >
                {{ form.processing ? 'Memproses...' : 'Simpan kata sandi baru' }}
            </PrimaryButton>
        </form>
    </GuestLayout>
</template>
