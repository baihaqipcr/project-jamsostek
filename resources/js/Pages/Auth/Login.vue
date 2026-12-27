<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import AuthPasswordField from '@/Components/AuthPasswordField.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const page = usePage();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const emailError = computed(() => form.errors.email || page.props.errors?.email);

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Masuk Petugas" />

        <div class="mb-7">
            <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-slate-900">
                Masuk Petugas
            </h1>
            <p class="mt-2 text-sm leading-6 text-slate-600">
                Gunakan akun Bidang KSI yang terdaftar untuk melanjutkan.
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
                    :aria-invalid="Boolean(emailError)"
                    :aria-describedby="emailError ? 'email-error' : undefined"
                />
                <InputError id="email-error" role="alert" class="mt-1.5" :message="emailError" />
            </div>

            <AuthPasswordField
                id="password"
                v-model="form.password"
                label="Kata sandi"
                autocomplete="current-password"
                :error="form.errors.password"
            />

            <div class="flex items-center justify-between gap-3">
                <label for="remember" class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm text-slate-700">
                    <Checkbox
                        id="remember"
                        name="remember"
                        class="auth-checkbox"
                        v-model:checked="form.remember"
                    />
                    <span>Ingat saya</span>
                </label>
                <Link
                    v-if="canResetPassword"
                    :href="route('password.request')"
                    class="text-sm font-medium text-[#087A43] underline-offset-4 hover:text-[#066235] hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#087A43] focus-visible:ring-offset-2"
                >
                    Lupa kata sandi?
                </Link>
            </div>

            <PrimaryButton
                type="submit"
                class="auth-primary-button w-full"
                :disabled="form.processing"
            >
                {{ form.processing ? 'Memproses...' : 'Masuk' }}
            </PrimaryButton>
        </form>

        <div class="mt-7 border-t border-slate-200 pt-5 text-center text-sm text-slate-600">
            Belum punya akun?
            <Link
                :href="route('register')"
                class="ml-1 font-semibold text-[#087A43] underline-offset-4 hover:text-[#066235] hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#087A43] focus-visible:ring-offset-2"
            >
                Daftar akun
            </Link>
        </div>
    </GuestLayout>
</template>
