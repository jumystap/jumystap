import axios from 'axios';

let request = null;

// Курсы для заявки грузятся при первом открытии модалки, а не с каждой страницей: список
// меняется только из админки, и сервер отдаёт его из кэша. Повторные открытия на той же
// странице берут уже загруженный список; после ошибки следующий вызов пробует заново.
export function loadApplicationCourses() {
    if (!request) {
        request = axios.get('/application-courses')
            .then(({ data }) => data)
            .catch((error) => {
                request = null;
                throw error;
            });
    }

    return request;
}
