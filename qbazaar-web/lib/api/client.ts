import type { AxiosInstance, AxiosRequestConfig, CreateAxiosDefaults } from 'axios';
import { addDeviceId } from './device-id';
import { addPageLanguage } from './page-language';

/**
 * Settings of the shared axios instance every call to the API goes through.
 *
 * In development NEXT_PUBLIC_API_URL points at the Prism mock server
 * (`http://localhost:4010`) until each endpoint exists in the real backend,
 * then it can be flipped to `http://localhost:8000`.
 */
const API_DEFAULTS: CreateAxiosDefaults = {
  baseURL: process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:4010',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
  withCredentials: false,
  timeout: 15_000,
};

type InstanceSetup = (instance: AxiosInstance) => void;

const pendingSetups: InstanceSetup[] = [];
let createdInstance: AxiosInstance | null = null;
let instanceLoad: Promise<AxiosInstance> | null = null;

/**
 * The shared instance, created on the first call to the API. axios (about 24 KB with the Buffer
 * polyfill it brings) loads only then, so it stays out of the JavaScript every page loads first,
 * and a page that never calls the API, as a signed-out visitor's listing, never loads it.
 */
export function loadApiInstance(): Promise<AxiosInstance> {
  instanceLoad ??= import('axios').then(
    ({ default: axios }) => {
      const instance = axios.create(API_DEFAULTS);
      // Here, not in the auth interceptors: those install in an effect, after the first calls.
      instance.interceptors.request.use(addPageLanguage);
      instance.interceptors.request.use(addDeviceId);
      createdInstance = instance;
      for (const setup of pendingSetups.splice(0)) setup(instance);
      return instance;
    },
    (error: unknown) => {
      // A failed chunk load must not fail every later call too.
      instanceLoad = null;
      throw error;
    },
  );
  return instanceLoad;
}

/** Runs `setup` on the shared instance before its first request, or at once if it exists. */
export function onApiInstance(setup: InstanceSetup): void {
  if (createdInstance) setup(createdInstance);
  else pendingSetups.push(setup);
}

export type Api = Pick<AxiosInstance, 'request' | 'get' | 'delete' | 'post' | 'put' | 'patch'>;

/** The verbs of the shared instance: each waits for it, then calls it with the same arguments. */
export const api: Api = {
  request: <T, R, D>(config: AxiosRequestConfig<D>) =>
    loadApiInstance().then((instance) => instance.request<T, R, D>(config)),
  get: <T, R, D>(url: string, config?: AxiosRequestConfig<D>) =>
    loadApiInstance().then((instance) => instance.get<T, R, D>(url, config)),
  delete: <T, R, D>(url: string, config?: AxiosRequestConfig<D>) =>
    loadApiInstance().then((instance) => instance.delete<T, R, D>(url, config)),
  post: <T, R, D>(url: string, data?: D, config?: AxiosRequestConfig<D>) =>
    loadApiInstance().then((instance) => instance.post<T, R, D>(url, data, config)),
  put: <T, R, D>(url: string, data?: D, config?: AxiosRequestConfig<D>) =>
    loadApiInstance().then((instance) => instance.put<T, R, D>(url, data, config)),
  patch: <T, R, D>(url: string, data?: D, config?: AxiosRequestConfig<D>) =>
    loadApiInstance().then((instance) => instance.patch<T, R, D>(url, data, config)),
};
