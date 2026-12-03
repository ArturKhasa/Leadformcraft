import { ref } from 'vue';
import { errorMessage } from './format';

/** Общий индикатор «сохраняется / сохранено / ошибка» для автосохранения редактора. */
export function useSaveStatus() {
    const pending = ref(0);
    const error = ref('');
    const savedOnce = ref(false);

    async function track(promise) {
        pending.value++;
        try {
            const result = await promise;
            error.value = '';
            savedOnce.value = true;
            return result;
        } catch (exception) {
            error.value = errorMessage(exception, 'Не удалось сохранить изменения.');
            throw exception;
        } finally {
            pending.value--;
        }
    }

    return { pending, error, savedOnce, track };
}

/** Откладывает вызов отдельно для каждого ключа; flush() выполняет всё отложенное сразу. */
export function debounceByKey(callback, delay = 600) {
    const timers = new Map();

    function run(key) {
        const entry = timers.get(key);
        if (!entry) {
            return Promise.resolve();
        }
        clearTimeout(entry.timer);
        timers.delete(key);
        return Promise.resolve(callback(...entry.args)).catch(() => {});
    }

    return {
        schedule(key, ...args) {
            clearTimeout(timers.get(key)?.timer);
            timers.set(key, { args, timer: setTimeout(() => run(key), delay) });
        },
        cancel(key) {
            clearTimeout(timers.get(key)?.timer);
            timers.delete(key);
        },
        flush() {
            return Promise.all([...timers.keys()].map(run));
        },
    };
}
